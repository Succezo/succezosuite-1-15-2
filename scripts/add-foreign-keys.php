<?php
/**
 * SuccezoSuite — add foreign keys (CLI only, dry-run by default).
 *
 * Why a script and not a blind ALTER: adding a FK to a table that already
 * has orphan rows fails, and on a large table it can lock writes. So this
 * script (1) runs the same orphan checks as scripts/check-integrity.php and
 * refuses to alter anything while orphans exist, then (2) adds each FK
 * individually, reporting added / already-present / failed per FK.
 *
 * Usage:
 *   php scripts/add-foreign-keys.php            # dry run: report only
 *   php scripts/add-foreign-keys.php --apply    # actually add the FKs
 *
 * Column types are all VARCHAR(64) primary keys in schema_current.sql, so
 * the FK types match. Actions are chosen per relation: RESTRICT where a
 * delete must be blocked (a service with bookings, an invoice with
 * payments), SET NULL where the app already nulls the reference on delete
 * (products.category_id), CASCADE where the child is meaningless without
 * the parent (reviews/cart rows of a deleted product, queue rows).
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';

$apply = in_array('--apply', $argv, true);
$fks = [
    // [constraint name, child, column, parent, parent column, action]
    ['fk_bookings_service', 'bookings', 'service_id', 'services', 'id', 'RESTRICT'],
    ['fk_bookings_admin', 'bookings', 'admin_id', 'admins', 'id', 'RESTRICT'],
    ['fk_orders_admin', 'orders', 'admin_id', 'admins', 'id', 'RESTRICT'],
    ['fk_products_admin', 'products', 'admin_id', 'admins', 'id', 'RESTRICT'],
    ['fk_products_category', 'products', 'category_id', 'product_categories', 'id', 'SET NULL'],
    ['fk_reviews_product', 'product_reviews', 'product_id', 'products', 'id', 'CASCADE'],
    ['fk_cart_product', 'cart', 'product_id', 'products', 'id', 'CASCADE'],
    ['fk_invoices_admin', 'invoices', 'admin_id', 'admins', 'id', 'RESTRICT'],
    ['fk_payments_invoice', 'payments', 'invoice_id', 'invoices', 'id', 'RESTRICT'],
    ['fk_media_admin', 'media', 'admin_id', 'admins', 'id', 'RESTRICT'],
    ['fk_landing_admin', 'landing_pages', 'admin_id', 'admins', 'id', 'RESTRICT'],
    ['fk_waqueue_admin', 'bm4_wa_queue', 'admin_id', 'admins', 'id', 'CASCADE'],
];

$pdo = Database::getConnection();
$orphans = 0;
foreach ($fks as [$name, $child, $col, $parent, $pcol]) {
    try {
        $s = $pdo->prepare("SELECT COUNT(*) FROM `$child` c LEFT JOIN `$parent` p ON p.`$pcol` = c.`$col` WHERE c.`$col` IS NOT NULL AND p.`$pcol` IS NULL");
        $s->execute(); $orphans += (int)$s->fetchColumn();
    } catch (Throwable) { /* missing table: reported below per FK */ }
}
if ($orphans > 0) {
    echo "REFUSED: $orphans orphan row(s) found. Run php scripts/check-integrity.php, clean them up, then re-run.\n";
    exit(2);
}
foreach ($fks as [$name, $child, $col, $parent, $pcol, $action]) {
    $onDelete = $action === 'SET NULL' ? 'ON DELETE SET NULL' : ($action === 'CASCADE' ? 'ON DELETE CASCADE' : 'ON DELETE RESTRICT');
    if (!$apply) { echo "WOULD ADD $name: $child.$col -> $parent.$pcol $onDelete\n"; continue; }
    try {
        $pdo->exec("ALTER TABLE `$child` ADD CONSTRAINT `$name` FOREIGN KEY (`$col`) REFERENCES `$parent` (`$pcol`) $onDelete");
        echo "ADDED $name\n";
    } catch (Throwable $e) {
        $msg = $e->getMessage();
        echo (stripos($msg, 'Duplicate') !== false || stripos($msg, 'already exists') !== false ? "EXISTS $name\n" : "FAILED $name: $msg\n");
    }
}
echo $apply ? "Done.\n" : "Dry run only — nothing changed. Re-run with --apply to add the FKs.\n";
