<?php
/**
 * BookMe16 — session list & individual revoke (1.15.2).
 *
 * Browser sessions are PHP file sessions, so the app cannot enumerate
 * them from disk. Instead each authenticated browser session registers
 * itself here (a SHA-256 hash of the session id — never the id itself —
 * plus user agent, IP and last-seen time). current_user() registers the
 * session on first sight (so logins from before this release are adopted
 * automatically) and refuses a session whose hash sits in the revoked
 * table. Revoking one session inserts its hash into the revoked table
 * and deletes its row; the browser holding it is signed out on its next
 * request, and it cannot re-register because the revoked hash is checked
 * first. Revoked hashes are kept (the table stays tiny: one row per
 * revoke) and pruned only of entries older than 90 days.
 *
 * Every method swallows storage failures: session bookkeeping must never
 * break authentication. Timestamps use PHP time, not NOW(), so the code
 * works on MySQL and SQLite alike.
 */
class BookMe16
{
    public static function ensureTables(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS bm16_sessions (session_key VARCHAR(64) PRIMARY KEY, admin_id VARCHAR(64) NOT NULL, user_agent VARCHAR(255) NOT NULL DEFAULT '', ip VARCHAR(64) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, last_seen DATETIME NOT NULL)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS bm16_revoked_sessions (session_key VARCHAR(64) PRIMARY KEY, admin_id VARCHAR(64) NOT NULL, revoked_at DATETIME NOT NULL)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS bm16_idx_sessions_admin ON bm16_sessions (admin_id)");
    }

    public static function keyFor(string $sessionId): string { return hash('sha256', $sessionId); }

    /** Register or touch a session. Returns false when the session was revoked. */
    public static function register(PDO $pdo, string $adminId, string $sessionId): bool
    {
        if ($sessionId === '') return true;
        try {
            self::ensureTables($pdo);
            $key = self::keyFor($sessionId);
            $r = $pdo->prepare("SELECT 1 FROM bm16_revoked_sessions WHERE session_key=?");
            $r->execute([$key]);
            if ($r->fetchColumn()) return false;
            $now = date('Y-m-d H:i:s');
            $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
            $ip = substr((string)(function_exists('get_client_ip') ? get_client_ip() : ($_SERVER['REMOTE_ADDR'] ?? '')), 0, 64);
            $s = $pdo->prepare("SELECT last_seen FROM bm16_sessions WHERE session_key=?");
            $s->execute([$key]);
            $row = $s->fetch();
            if (!$row) {
                $pdo->prepare("INSERT INTO bm16_sessions (session_key, admin_id, user_agent, ip, created_at, last_seen) VALUES (?,?,?,?,?,?)")->execute([$key, $adminId, $ua, $ip, $now, $now]);
            } elseif (strtotime((string)$row['last_seen']) < time() - 300) {
                // Touch at most every 5 minutes: last_seen accuracy is enough
                // for a session list, and per-request writes would be waste.
                $pdo->prepare("UPDATE bm16_sessions SET last_seen=?, user_agent=?, ip=? WHERE session_key=?")->execute([$now, $ua, $ip, $key]);
            }
            return true;
        } catch (Throwable) { return true; }
    }

    /** Sessions for one business, newest first. `current` marks this browser. */
    public static function listForAdmin(PDO $pdo, string $adminId, string $currentSessionId): array
    {
        try {
            self::ensureTables($pdo);
            $s = $pdo->prepare("SELECT session_key, user_agent, ip, created_at, last_seen FROM bm16_sessions WHERE admin_id=? ORDER BY last_seen DESC LIMIT 100");
            $s->execute([$adminId]);
            $out = [];
            foreach ($s->fetchAll() as $row) {
                $row['current'] = $currentSessionId !== '' && hash_equals((string)$row['session_key'], self::keyFor($currentSessionId));
                $row['session_key'] = substr((string)$row['session_key'], 0, 12);
                $out[] = $row;
            }
            return $out;
        } catch (Throwable) { return []; }
    }

    /** Revoke one session (by its truncated key as shown in the list). */
    public static function revoke(PDO $pdo, string $adminId, string $truncatedKey): bool
    {
        try {
            self::ensureTables($pdo);
            $s = $pdo->prepare("SELECT session_key FROM bm16_sessions WHERE admin_id=? AND session_key LIKE ?");
            $s->execute([$adminId, $truncatedKey . '%']);
            $full = (string)$s->fetchColumn();
            if ($full === '') return false;
            $now = date('Y-m-d H:i:s');
            // Portable upsert: check-then-insert works on MySQL and SQLite
            // alike (a duplicate revoke is a no-op, not an error).
            $chk = $pdo->prepare("SELECT 1 FROM bm16_revoked_sessions WHERE session_key=?"); $chk->execute([$full]);
            if (!$chk->fetchColumn()) $pdo->prepare("INSERT INTO bm16_revoked_sessions (session_key, admin_id, revoked_at) VALUES (?,?,?)")->execute([$full, $adminId, $now]);
            $pdo->prepare("DELETE FROM bm16_sessions WHERE session_key=?")->execute([$full]);
            return true;
        } catch (Throwable) { return false; }
    }

    /** Revoke every session except the current one. Returns the count revoked. */
    public static function revokeOthers(PDO $pdo, string $adminId, string $currentSessionId): int
    {
        try {
            self::ensureTables($pdo);
            $current = $currentSessionId !== '' ? self::keyFor($currentSessionId) : '';
            $s = $pdo->prepare("SELECT session_key FROM bm16_sessions WHERE admin_id=? AND session_key<>?");
            $s->execute([$adminId, $current]);
            $keys = $s->fetchAll(PDO::FETCH_COLUMN);
            $now = date('Y-m-d H:i:s');
            foreach ($keys as $k) {
                $chk = $pdo->prepare("SELECT 1 FROM bm16_revoked_sessions WHERE session_key=?"); $chk->execute([(string)$k]);
                if (!$chk->fetchColumn()) $pdo->prepare("INSERT INTO bm16_revoked_sessions (session_key, admin_id, revoked_at) VALUES (?,?,?)")->execute([(string)$k, $adminId, $now]);
            }
            $pdo->prepare("DELETE FROM bm16_sessions WHERE admin_id=? AND session_key<>?")->execute([$adminId, $current]);
            return count($keys);
        } catch (Throwable) { return 0; }
    }

    /** Remove one session row (logout of this browser). No revoked entry:
     *  a deliberate logout is not a revoke, and the next login gets a fresh id. */
    public static function deleteSession(PDO $pdo, string $sessionId): void
    {
        if ($sessionId === '') return;
        try {
            self::ensureTables($pdo);
            $pdo->prepare("DELETE FROM bm16_sessions WHERE session_key=?")->execute([self::keyFor($sessionId)]);
        } catch (Throwable) {}
    }
}
