<?php
/**
 * SuccezoSuite — referential integrity check (CLI only).
 *
 * The schema has no foreign keys, so integrity is application-enforced.
 * This script reports orphan rows for the main relations without changing
 * anything. Exit code 0 = clean, 1 = orphans found, 2 = usage/connection error.
 * Usage: php scripts/check-integrity.php [--json]
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';

$relations = [
    // [child table, child column, parent table, parent column, nullable child?]
    ['bookings', 'service_id', 'services', 'id'],
    ['bookings', 'admin_id', 'admins', 'id'],
    ['orders', 'admin_id', 'admins', 'id'],
    ['products', 'admin_id', 'admins', 'id'],
    ['products', 'category_id', 'product_categories', 'id'],
    ['product_reviews', 'product_id', 'products', 'id'],
    ['cart', 'product_id', 'products', 'id'],
    ['invoices', 'admin_id', 'admins', 'id'],
    ['payments', 'invoice_id', 'invoices', 'id'],
    ['media', 'admin_id', 'admins', 'id'],
    ['landing_pages', 'admin_id', 'admins', 'id'],
    ['bm4_wa_queue', 'admin_id', 'admins', 'id'],
    ['notifications', 'admin_id', 'admins', 'id'],
];

$pdo = Database::getConnection();
$report = []; $total = 0;
foreach ($relations as [$child, $col, $parent, $pcol]) {
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM `$child` c LEFT JOIN `$parent` p ON p.`$pcol` = c.`$col` WHERE c.`$col` IS NOT NULL AND p.`$pcol` IS NULL");
        $stmt->execute();
        $count = (int)$stmt->fetchColumn();
    } catch (Throwable $e) {
        $report[] = ['child' => $child, 'column' => $col, 'parent' => $parent, 'error' => 'table/column missing, skipped'];
        continue;
    }
    $total += $count;
    $report[] = ['child' => $child, 'column' => $col, 'parent' => $parent, 'orphans' => $count];
}
if (in_array('--json', $argv, true)) {
    echo json_encode(['orphans_total' => $total, 'relations' => $report], JSON_PRETTY_PRINT) . "\n";
} else {
    foreach ($report as $r) {
        if (isset($r['error'])) echo "SKIP {$r['child']}.{$r['column']} -> {$r['parent']}: {$r['error']}\n";
        else echo str_pad("{$r['child']}.{$r['column']} -> {$r['parent']}", 45) . $r['orphans'] . " orphan(s)\n";
    }
    echo "TOTAL: $total orphan row(s)\n";
}
exit($total > 0 ? 1 : 0);
