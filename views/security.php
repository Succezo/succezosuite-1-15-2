<?php
/**
 * Security (V1.3) — TOTP two-factor authentication + backup codes.
 * Admin-only. Setup: a secret is generated, kept in the session (never
 * in the DB) until the user proves it with a code from their authenticator
 * app; only then is it stored. Disable requires password + code.
 * Recovery: backup codes (hashed, single use) on the login 2FA screen,
 * or a password reset via email, which disables 2FA (audited).
 */
require_once __DIR__ . "/_init.php";
require_once __DIR__ . "/../includes/bookme-13.php";
if (!in_array($user['role'], ['admin', 'super_admin'], true)) { http_response_code(403); exit('Admin only'); }

$pdo->exec("CREATE TABLE IF NOT EXISTS bm13_totp (admin_id VARCHAR(64) PRIMARY KEY, secret VARCHAR(64) NOT NULL, enabled TINYINT(1) DEFAULT 1, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE IF NOT EXISTS bm13_backup_codes (id VARCHAR(64) PRIMARY KEY, admin_id VARCHAR(64) NOT NULL, code_hash VARCHAR(255) NOT NULL, used_at DATETIME NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)");

$msg = ''; $error = '';
try { $s = $pdo->prepare("SELECT * FROM bm13_totp WHERE admin_id=? AND enabled=1"); $s->execute([$user['id']]); $totp = $s->fetch(); } catch (Throwable) { $totp = false; }
try { $s = $pdo->prepare("SELECT COUNT(*) FROM bm13_backup_codes WHERE admin_id=? AND used_at IS NULL"); $s->execute([$user['id']]); $backupLeft = (int)$s->fetchColumn(); } catch (Throwable) { $backupLeft = 0; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfToken();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'setup_start' && !$totp) {
            $_SESSION['pending_totp_secret'] = BookMe13::totpSecret();
            $msg = 'Secret generated — scan it (manual entry below) and enter a code to confirm.';
        } elseif ($action === 'setup_confirm' && !$totp && !empty($_SESSION['pending_totp_secret'])) {
            $secret = (string)$_SESSION['pending_totp_secret'];
            if (!BookMe13::verifyTotp($secret, (string)($_POST['code'] ?? ''))) throw new InvalidArgumentException('That code does not match — check the time on your phone and try again.');
            $pdo->prepare("INSERT INTO bm13_totp (admin_id, secret, enabled) VALUES (?,?,1) ON DUPLICATE KEY UPDATE secret=VALUES(secret), enabled=1")->execute([$user['id'], $secret]);
            $pdo->prepare("UPDATE admins SET two_factor=1 WHERE id=?")->execute([$user['id']]);
            $codes = BookMe13::backupCodes();
            $pdo->prepare("DELETE FROM bm13_backup_codes WHERE admin_id=?")->execute([$user['id']]);
            foreach ($codes as $c) $pdo->prepare("INSERT INTO bm13_backup_codes (id, admin_id, code_hash) VALUES (?,?,?)")->execute([bin2hex(random_bytes(16)), $user['id'], password_hash($c, PASSWORD_DEFAULT)]);
            $_SESSION['new_backup_codes'] = $codes;
            unset($_SESSION['pending_totp_secret']);
            audit_log($user['id'], '2fa_enabled', 'admin', $user['id']);
            $totp = ['enabled' => 1]; $backupLeft = count($codes);
            $msg = 'Two-factor authentication is ON. Save the backup codes below — each works once, and they are shown only this once.';
        } elseif ($action === 'disable' && $totp) {
            $stmt = $pdo->prepare("SELECT password FROM admins WHERE id=?"); $stmt->execute([$user['id']]); $hash = $stmt->fetchColumn();
            if (!password_verify((string)($_POST['password'] ?? ''), (string)$hash)) throw new InvalidArgumentException('Password is incorrect.');
            if (!BookMe13::verifyTotp((string)$totp['secret'], (string)($_POST['code'] ?? ''))) throw new InvalidArgumentException('That code does not match.');
            $pdo->prepare("DELETE FROM bm13_totp WHERE admin_id=?")->execute([$user['id']]);
            $pdo->prepare("DELETE FROM bm13_backup_codes WHERE admin_id=?")->execute([$user['id']]);
            $pdo->prepare("UPDATE admins SET two_factor=0 WHERE id=?")->execute([$user['id']]);
            audit_log($user['id'], '2fa_disabled', 'admin', $user['id']);
            $totp = false; $backupLeft = 0;
            $msg = 'Two-factor authentication is OFF.';
        } elseif ($action === 'revoke_session') {
            require_once __DIR__ . '/../includes/bookme-16.php';
            if (BookMe16::revoke($pdo, (string)$user['id'], (string)($_POST['key'] ?? ''))) { audit_log($user['id'], 'session_revoked', 'admin', $user['id']); $msg = 'That session was signed out.'; }
            else $error = 'Session not found.';
        } elseif ($action === 'revoke_others') {
            require_once __DIR__ . '/../includes/bookme-16.php';
            $n = BookMe16::revokeOthers($pdo, (string)$user['id'], session_id());
            audit_log($user['id'], 'sessions_revoked', 'admin', $user['id']);
            $msg = $n > 0 ? "Signed out $n other session(s)." : 'No other sessions to sign out.';
        } elseif ($action === 'revoke_all') {
            $stmt = $pdo->prepare("SELECT password FROM admins WHERE id=?"); $stmt->execute([$user['id']]); $hash = $stmt->fetchColumn();
            if (!password_verify((string)($_POST['password'] ?? ''), (string)$hash)) throw new InvalidArgumentException('Password is incorrect.');
            $current = (int)(get_setting('session_version', '0', (string)$user['id']) ?: 0);
            $next = $current + 1;
            set_setting($pdo, 'session_version', (string)$next, (string)$user['id']);
            $_SESSION['session_version'] = (string)$next;
            audit_log($user['id'], 'sessions_revoked', 'admin', $user['id']);
            $msg = 'Signed out everywhere else. This browser stays signed in; every other session must sign in again.';
        } elseif ($action === 'regen_codes' && $totp) {
            if (!BookMe13::verifyTotp((string)$totp['secret'], (string)($_POST['code'] ?? ''))) throw new InvalidArgumentException('That code does not match.');
            $codes = BookMe13::backupCodes();
            $pdo->prepare("DELETE FROM bm13_backup_codes WHERE admin_id=?")->execute([$user['id']]);
            foreach ($codes as $c) $pdo->prepare("INSERT INTO bm13_backup_codes (id, admin_id, code_hash) VALUES (?,?,?)")->execute([bin2hex(random_bytes(16)), $user['id'], password_hash($c, PASSWORD_DEFAULT)]);
            $_SESSION['new_backup_codes'] = $codes; $backupLeft = count($codes);
            $msg = 'New backup codes generated — old ones no longer work. Save these now.';
        }
    } catch (InvalidArgumentException $e) { $error = $e->getMessage(); }
    catch (Throwable $e) { error_log('Security: ' . $e->getMessage()); $error = 'Could not complete that step.'; }
}
$pendingSecret = $_SESSION['pending_totp_secret'] ?? '';
try { require_once __DIR__ . '/../includes/bookme-16.php'; $sessions = BookMe16::listForAdmin($pdo, (string)$user['id'], session_id()); } catch (Throwable) { $sessions = []; }
$currentView = 'security'; $pageTitle = 'Security & 2FA';
include __DIR__ . '/../templates/layout.php';
?>
<div class="space-y-4 max-w-3xl">
    <div><h1 class="text-2xl font-bold text-gray-800">Security &amp; Two-Factor Authentication</h1><p class="text-sm text-gray-500">Status: <strong><?= $totp ? '✅ 2FA ON' : '⬜ 2FA OFF' ?></strong> · Unused backup codes: <?= (int)$backupLeft ?></p></div>
    <?php if ($msg): ?><p role="status" class="bg-green-50 text-green-800 p-3 rounded-lg text-sm"><?= htmlspecialchars($msg) ?></p><?php endif; ?>
    <?php if ($error): ?><p role="alert" class="bg-red-50 text-red-700 p-3 rounded-lg text-sm"><?= htmlspecialchars($error) ?></p><?php endif; ?>
    <?php if (!empty($_SESSION['new_backup_codes'])): ?><div class="bg-amber-50 border border-amber-200 rounded-xl p-5"><h2 class="font-semibold">🔑 Backup codes — save these now, shown only once</h2><p class="text-sm text-gray-600 mt-1">Each code works once, on the 2FA login screen, if you lose your authenticator app.</p><div class="grid grid-cols-2 gap-2 mt-3 font-mono text-sm"><?php foreach ($_SESSION['new_backup_codes'] as $c): ?><div class="bg-white border rounded p-2"><?= htmlspecialchars($c) ?></div><?php endforeach; ?></div></div><?php unset($_SESSION['new_backup_codes']); endif; ?>
    <?php if (!$totp && !$pendingSecret): ?>
    <div class="bg-white rounded-xl border p-5"><h2 class="font-semibold">Enable 2FA</h2><p class="text-sm text-gray-500 mt-1">After you enable it, login will ask for a 6-digit code from your authenticator app (Google/Microsoft Authenticator, etc.) in addition to your password.</p>
    <form method="post" class="mt-3"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>"><input type="hidden" name="action" value="setup_start"><button class="bg-brand-600 text-white px-4 py-2 rounded-lg text-sm">Generate secret →</button></form></div>
    <?php elseif (!$totp && $pendingSecret): ?>
    <div class="bg-white rounded-xl border p-5"><h2 class="font-semibold">Step 2 — add this account to your authenticator app</h2>
    <p class="text-sm text-gray-500 mt-2">Manual entry (no QR image is generated — a QR service would receive your secret, so SuccezoSuite does not use one):</p>
    <p class="text-sm mt-2">Account: <code><?= htmlspecialchars($user['email']) ?></code><br>Secret: <code class="font-mono bg-gray-100 px-2 py-1 rounded"><?= htmlspecialchars($pendingSecret) ?></code><br>Issuer: BookMe · Algorithm: SHA1 · Digits: 6 · Period: 30s</p>
    <p class="text-xs text-gray-400 mt-2 break-all">Authenticator URI (copy into an app that accepts it): <?= htmlspecialchars(BookMe13::otpauthUrl($pendingSecret, (string)$user['email'])) ?></p>
    <form method="post" class="mt-4 flex gap-2"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>"><input type="hidden" name="action" value="setup_confirm"><input aria-label="6-digit code" name="code" inputmode="numeric" maxlength="6" required placeholder="6-digit code" class="border rounded-lg px-3 py-2 text-sm"><button class="bg-brand-600 text-white px-4 py-2 rounded-lg text-sm">Confirm &amp; enable</button></form></div>
    <?php else: ?>
    <div class="bg-white rounded-xl border p-5"><h2 class="font-semibold">2FA is on</h2><p class="text-sm text-gray-500 mt-1">Login will ask for a code. If you lose your phone, use a backup code, or reset your password by email (that disables 2FA, and is audited).</p>
    <form method="post" class="mt-4 space-y-2"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>"><input type="hidden" name="action" value="regen_codes"><input aria-label="Current 6-digit code" name="code" inputmode="numeric" maxlength="6" required placeholder="Current 6-digit code" class="border rounded-lg px-3 py-2 text-sm block"><button class="border rounded-lg px-4 py-2 text-sm">Generate new backup codes</button></form>
    <form method="post" class="mt-4 space-y-2 border-t pt-4"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>"><input type="hidden" name="action" value="disable"><input aria-label="Current password" type="password" name="password" required placeholder="Current password" class="border rounded-lg px-3 py-2 text-sm block"><input aria-label="Current 6-digit code" name="code" inputmode="numeric" maxlength="6" required placeholder="Current 6-digit code" class="border rounded-lg px-3 py-2 text-sm block"><button class="text-red-600 border border-red-200 rounded-lg px-4 py-2 text-sm">Disable 2FA</button></form></div>
    <?php endif; ?>
    <div class="bg-white rounded-xl border p-5"><h2 class="font-semibold">Signed-in sessions</h2><p class="text-sm text-gray-500 mt-1">Every browser signed in as this account. Revoking a session signs that browser out on its next request.</p><?php if (!$sessions): ?><p class="text-sm text-gray-400 mt-3">No sessions recorded yet — this browser is registered on its next page load.</p><?php else: ?><div class="mt-3 space-y-2"><?php foreach ($sessions as $sess): ?><div class="flex items-center justify-between gap-3 border rounded-lg px-3 py-2 text-sm"><div class="min-w-0"><div class="font-medium truncate"><?= htmlspecialchars($sess['user_agent'] !== '' ? $sess['user_agent'] : 'Unknown browser') ?><?= $sess['current'] ? ' <span class="text-green-600">(this browser)</span>' : '' ?></div><div class="text-xs text-gray-500"><?= htmlspecialchars($sess['ip']) ?> • last seen <?= htmlspecialchars($sess['last_seen']) ?></div></div><?php if (!$sess['current']): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>"><input type="hidden" name="action" value="revoke_session"><input type="hidden" name="key" value="<?= htmlspecialchars($sess['session_key']) ?>"><button class="text-red-600 border border-red-200 rounded-lg px-3 py-1 text-xs">Revoke</button></form><?php endif; ?></div><?php endforeach; ?></div><form method="post" class="mt-3"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>"><input type="hidden" name="action" value="revoke_others"><button class="text-red-600 border border-red-200 rounded-lg px-4 py-2 text-sm">Sign out all other sessions</button></form><?php endif; ?></div>
    <div class="bg-white rounded-xl border p-5"><h2 class="font-semibold">Sign out everywhere else</h2><p class="text-sm text-gray-500 mt-1">Ends all other signed-in sessions for this account without changing your password. (Changing your password also ends other sessions, because each session is tied to the current password.)</p><form method="post" class="mt-4 space-y-2"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>"><input type="hidden" name="action" value="revoke_all"><input type="password" name="password" required placeholder="Current password" class="border rounded-lg px-3 py-2 text-sm block" aria-label="Current password"><button class="text-red-600 border border-red-200 rounded-lg px-4 py-2 text-sm">Sign out everywhere else</button></form></div>
    <div class="bg-white rounded-xl border p-5 text-sm text-gray-500">Honest limit: the TOTP secret is stored in the database (it must be, to verify codes). If your database is compromised, 2FA alone does not protect the account — keep database access restricted, as with passwords.</div>
</div>
<?php include __DIR__ . '/../templates/layout_end.php'; ?>
