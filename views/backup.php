<?php
/**
 * Backup & Restore (V1.3) — full database backup as a downloadable SQL
 * file, and restore from an uploaded SQL file. Admin-only.
 * Safety (V1.10): restore requires your current password + a confirmation
 * checkbox, accepts only CREATE TABLE / INSERT / REPLACE statements, and
 * is capped at 20 MB. It is NOT atomic for DDL (MySQL commits DDL
 * implicitly), so two things now protect a restore: (1) if ANY statement
 * in the file is disallowed, NOTHING is applied — previously disallowed
 * statements were skipped while the rest still applied, leaving a half
 * restored database; (2) a safety backup of the current database is
 * written to backups/ first, and the restore aborts if that write fails.
 * Excluded from backups: sessions, api_tokens, password_resets,
 * rate_limits (transient / credential material that must not travel).
 */
require_once __DIR__ . "/_init.php";
require_once __DIR__ . "/../includes/bookme-13.php";
if (!in_array($user['role'], ['admin', 'super_admin'], true)) { http_response_code(403); exit('Admin only'); }
$msg = ''; $error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'restore') {
    requireCsrfToken();
    try {
        $stmt = $pdo->prepare("SELECT password FROM admins WHERE id=?"); $stmt->execute([$user['id']]); $hash = $stmt->fetchColumn();
        if (!password_verify((string)($_POST['password'] ?? ''), (string)$hash)) throw new InvalidArgumentException('Password is incorrect — restore cancelled.');
        if (($_POST['confirm'] ?? '') !== 'yes') throw new InvalidArgumentException('Tick the confirmation box to restore.');
        $file = $_FILES['backup_file'] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new InvalidArgumentException('No backup file uploaded.');
        if (($file['size'] ?? 0) > 20 * 1024 * 1024) throw new InvalidArgumentException('Backup file is over the 20 MB limit.');
        $sql = file_get_contents($file['tmp_name']);
        if ($sql === false || trim($sql) === '') throw new InvalidArgumentException('Backup file is empty.');
        $stmts = BookMe13::splitSqlStatements($sql);
        // Validate-first: a file containing even one disallowed statement
        // (DROP, ALTER, UPDATE, DELETE, ...) aborts the whole restore.
        foreach ($stmts as $stmtSql) {
            if (!BookMe13::isRestoreStatementAllowed($stmtSql)) throw new InvalidArgumentException('Restore aborted: the file contains a statement that is not allowed (only CREATE TABLE / INSERT / REPLACE are accepted). Nothing was changed.');
        }
        // Safety backup of the current database before anything is replaced.
        $backupDir = __DIR__ . '/../backups';
        if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true) && !is_dir($backupDir)) throw new RuntimeException('Could not create the backups directory — restore cancelled.');
        $safetyFile = $backupDir . '/safety-' . date('Y-m-d-His') . '.sql';
        $dump = "-- BookMe safety backup before restore\n-- Generated: " . date('Y-m-d H:i:s') . "\n\n";
        $excludeSafety = ['sessions', 'api_tokens', 'password_resets', 'rate_limits'];
        foreach ($pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_NUM) as $row) {
            $table = (string)($row[0] ?? '');
            if ($table === '' || in_array($table, $excludeSafety, true)) continue;
            $create = $pdo->query("SHOW CREATE TABLE `" . str_replace('`', '', $table) . "`")->fetch();
            $dump .= ($create['Create Table'] ?? '') . ";\n";
            foreach ($pdo->query("SELECT * FROM `" . str_replace('`', '', $table) . "`") as $r) {
                $vals = array_map(static fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), array_values($r));
                $dump .= "INSERT INTO `" . $table . "` VALUES (" . implode(',', $vals) . ");\n";
            }
        }
        if (file_put_contents($safetyFile, $dump, LOCK_EX) === false) throw new RuntimeException('Could not write the safety backup — restore cancelled, nothing was changed.');
        $applied = 0; $failed = 0;
        foreach ($stmts as $stmtSql) {
            try { $pdo->exec($stmtSql); $applied++; } catch (Throwable $e) { error_log('Restore statement failed: ' . $e->getMessage()); $failed++; }
        }
        audit_log($user['id'], 'backup_restored', 'admin', $user['id'], ['applied' => $applied, 'failed' => $failed, 'safety_backup' => basename($safetyFile)]);
        $msg = "Restore finished: $applied statements applied, $failed failed. A safety backup of the previous database was saved as " . basename($safetyFile) . ". Check your data before relying on it.";
    } catch (InvalidArgumentException $e) { $error = $e->getMessage(); }
    catch (Throwable $e) { error_log('Restore: ' . $e->getMessage()); $error = 'Restore failed.'; }
}
$currentView = 'backup'; $pageTitle = 'Backup & Restore';
include __DIR__ . '/../templates/layout.php';
?>
<div class="space-y-4 max-w-3xl">
    <div><h1 class="text-2xl font-bold text-gray-800">Backup &amp; Restore</h1><p class="text-sm text-gray-500">A full database backup — not just CSV exports. The file contains password hashes, so store it securely and never share it.</p></div>
    <?php if ($msg): ?><p role="status" class="bg-green-50 text-green-800 p-3 rounded-lg text-sm"><?= htmlspecialchars($msg) ?></p><?php endif; ?>
    <?php if ($error): ?><p role="alert" class="bg-red-50 text-red-700 p-3 rounded-lg text-sm"><?= htmlspecialchars($error) ?></p><?php endif; ?>
    <div class="bg-white rounded-xl border p-5"><h2 class="font-semibold">⬇️ Download backup</h2><p class="text-sm text-gray-500 mt-1">All tables except sessions, api_tokens, password_resets and rate_limits. Structure + rows, as SQL.</p><a href="/api/backup.php?action=download" class="inline-block mt-3 bg-brand-600 text-white px-4 py-2 rounded-lg text-sm">Download SQL backup</a></div>
    <div class="bg-white rounded-xl border p-5"><h2 class="font-semibold">⬆️ Restore from backup</h2><p class="text-sm text-red-600 mt-1">Restore replaces data. A safety backup of the current database is saved automatically before restoring, and a file containing any disallowed statement is rejected in full.</p>
    <form method="post" enctype="multipart/form-data" class="mt-3 space-y-3"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>"><input type="hidden" name="action" value="restore">
    <input type="file" name="backup_file" accept=".sql,text/plain" required class="block text-sm">
    <input aria-label="Current password" type="password" name="password" required placeholder="Current password" class="border rounded-lg px-3 py-2 text-sm block">
    <label class="text-sm flex gap-2"><input type="checkbox" name="confirm" value="yes" required> I understand this restore will replace data in this database.</label>
    <button class="bg-red-600 text-white px-4 py-2 rounded-lg text-sm">Restore backup</button></form></div>
</div>
<?php include __DIR__ . '/../templates/layout_end.php'; ?>
