<?php
/**
 * BookMe V1.3 — database backup download (admin only).
 * Streams a SQL dump: SHOW CREATE TABLE + INSERTs, via PDO quoting.
 * Excludes transient/credential tables: sessions, api_tokens,
 * password_resets, rate_limits. No password is ever in a shell command —
 * there is no mysqldump call at all.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/security_guard.php';

$user = require_auth();
if (!in_array($user['role'] ?? '', ['admin', 'super_admin'], true)) json_response(['error' => 'Admin only'], 403);
if (($_GET['action'] ?? '') !== 'download') json_response(['error' => 'Unknown action'], 404);

$pdo = Database::getConnection();
$exclude = ['sessions', 'api_tokens', 'password_resets', 'rate_limits'];
try {
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_NUM);
} catch (Throwable $e) { json_response(['error' => 'Could not list tables'], 500); }

header('Content-Type: application/sql; charset=utf-8');
header('Content-Disposition: attachment; filename="bookme-backup-' . date('Y-m-d-His') . '.sql"');
echo "-- SuccezoSuite database backup\n-- Generated: " . date('Y-m-d H:i:s') . "\n-- Contains password hashes: store securely, never share.\n-- Excluded: " . implode(', ', $exclude) . "\n\n";
foreach ($tables as $row) {
    $table = (string)($row[0] ?? '');
    if ($table === '' || in_array($table, $exclude, true)) continue;
    try {
        $create = $pdo->query("SHOW CREATE TABLE `" . str_replace('`', '', $table) . "`")->fetch();
        echo "-- Table: $table\n";
        echo ($create[1] ?? '') . ";\n\n";
        $data = $pdo->query("SELECT * FROM `" . str_replace('`', '', $table) . "`");
        $cols = [];
        for ($i = 0; $i < $data->columnCount(); $i++) { $meta = $data->getColumnMeta($i); $cols[] = '`' . ($meta['name'] ?? '') . '`'; }
        while ($r = $data->fetch(PDO::FETCH_NUM)) {
            $vals = [];
            foreach ($r as $v) $vals[] = $v === null ? 'NULL' : $pdo->quote((string)$v);
            echo "INSERT INTO `$table` (" . implode(',', $cols) . ") VALUES (" . implode(',', $vals) . ");\n";
        }
        echo "\n";
    } catch (Throwable $e) { echo "-- Skipped $table: " . str_replace("\n", ' ', $e->getMessage()) . "\n\n"; }
}
exit;
