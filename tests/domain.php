<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/billing.php';
require_once __DIR__ . '/../includes/inventory.php';
require_once __DIR__ . '/../includes/pos.php';
$pdo = Database::getConnection();
$adminId = $pdo->query('SELECT id FROM admins LIMIT 1')->fetchColumn();
if (!$adminId || getenv('BOOKME_TEST_DATABASE') !== DB_NAME) throw new RuntimeException('Set BOOKME_TEST_DATABASE to the disposable database name');
$pdo->beginTransaction();
try {
    $invoice = Billing::createInvoice($pdo, ['customer_name'=>'Test customer', 'items'=>[['description'=>'Consultation','quantity'=>2,'unit_price'=>100,'tax_rate'=>18]], 'paid_amount'=>100], $adminId);
    $saved = Billing::getInvoice($pdo, $invoice['id'], $adminId);
    if (abs((float)$saved['total_amount'] - 236) > 0.001) throw new RuntimeException('Expected total 236');
    if (abs((float)$saved['paid_amount'] - 100) > 0.001) throw new RuntimeException('Initial payment must be counted once');
    if (abs((float)$saved['balance_amount'] - 136) > 0.001) throw new RuntimeException('Expected outstanding balance 136');
    Billing::updatePayment($pdo, $invoice['id'], 136, 'cash', $adminId);
    $saved = Billing::getInvoice($pdo, $invoice['id'], $adminId);
    if ($saved['payment_status'] !== 'paid' || $saved['balance_amount'] != 0) throw new RuntimeException('Final payment must close the invoice');
    $product = Inventory::create($pdo, ['name'=>'Test product','selling_price'=>50,'stock_quantity'=>5], $adminId);
    Inventory::adjustStock($pdo, $product, -2, 'sale', null, null, 'Test sale', $adminId);
    if ((int)Inventory::item($pdo, $product, $adminId)['stock_quantity'] !== 3) throw new RuntimeException('Stock must decrease by sold quantity');
    $sale = POS::checkout($pdo, [['id'=>$product, 'quantity'=>2, 'price'=>1]], 'cash', $adminId);
    if ((float)$sale['total'] !== 100.0) throw new RuntimeException('Checkout must use server prices');
    if ((int)Inventory::item($pdo, $product, $adminId)['stock_quantity'] !== 1) throw new RuntimeException('Checkout must deduct stock');
    $report = POS::salesSummary($pdo, today(), today(), $adminId);
    if ((float)$report['total_sales'] < 100) throw new RuntimeException('Checkout must appear in sales reports');
    try {
        POS::checkout($pdo, [['id'=>$product, 'quantity'=>2]], 'cash', $adminId);
        throw new RuntimeException('Overselling must be rejected');
    } catch (DomainException) {}
    echo "PASS invoice totals, initial/final payments, stock adjustment, checkout prices, sales reporting and oversell rejection\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
