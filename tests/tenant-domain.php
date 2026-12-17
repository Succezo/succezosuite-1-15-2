<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/billing.php';
require __DIR__ . '/../includes/inventory.php';
require __DIR__ . '/../includes/pos.php';
if (getenv('BOOKME_TEST_DATABASE') !== DB_NAME || APP_ENV === 'production') throw new RuntimeException('Disposable database required');
$pdo = Database::getConnection();
$pdo->beginTransaction();
$count = 0;
function tenant_check(bool $condition, string $name): void {
    global $count;
    if (!$condition) throw new RuntimeException($name);
    $count++;
}
try {
    $a = generate_token(); $b = generate_token();
    $insert = $pdo->prepare("INSERT INTO admins (id,email,name,password,role) VALUES (?,?,'Tenant regression',?,'admin')");
    foreach ([$a,$b] as $id) $insert->execute([$id,$id.'@example.test',password_hash('Tenant-test-934821!',PASSWORD_DEFAULT)]);
    $invoice = Billing::createInvoice($pdo, ['customer_name'=>'Owner A private customer','items'=>[['description'=>'Private invoice','quantity'=>1,'unit_price'=>100]]], $a);
    tenant_check(Billing::getInvoice($pdo,$invoice['id'],$b) === false, 'Invoice must not be readable by another owner');
    tenant_check(Billing::getInvoice($pdo,$invoice['id'],$a)['total_amount'] == 100, 'Owner can read invoice');
    try { Billing::updatePayment($pdo,$invoice['id'],10,'cash',$b); throw new LogicException('Cross-owner payment accepted'); } catch (DomainException) { $count++; }
    tenant_check(Billing::getInvoice($pdo,$invoice['id'],$a)['paid_amount'] == 0, 'Rejected payment leaves balance unchanged');
    Billing::updatePayment($pdo,$invoice['id'],20,'cash',$a);
    tenant_check(Billing::getInvoice($pdo,$invoice['id'],$a)['paid_amount'] == 20, 'Owner payment succeeds');
    $customer = generate_token();
    $pdo->prepare("INSERT INTO customers (id,admin_id,name) VALUES (?,?,'Private customer')")->execute([$customer,$a]);
    try { Billing::createInvoice($pdo,['customer_id'=>$customer,'items'=>[['description'=>'Bad reference','unit_price'=>10]]],$b); throw new LogicException('Unowned customer reference accepted'); } catch (DomainException) { $count++; }
    $product = Inventory::create($pdo,['name'=>'Owner A private product','selling_price'=>50,'stock_quantity'=>5],$a);
    tenant_check(Inventory::item($pdo,$product,$b) === false, 'Product must not be readable by another owner');
    tenant_check(!in_array($product,array_column(Inventory::items($pdo,[],$b),'id'),true), 'Other owner listing excludes product');
    try { Inventory::update($pdo,$product,['name'=>'Changed by B'],$b); throw new LogicException('Cross-owner product update accepted'); } catch (DomainException) { $count++; }
    try { Inventory::adjustStock($pdo,$product,-1,'sale',null,null,'',$b); throw new LogicException('Cross-owner stock mutation accepted'); } catch (DomainException) { $count++; }
    try { POS::checkout($pdo,[['id'=>$product,'quantity'=>1]],'cash',$b); throw new LogicException('Cross-owner POS sale accepted'); } catch (DomainException) { $count++; }
    tenant_check(Inventory::item($pdo,$product,$a)['stock_quantity'] == 5, 'Rejected stock actions do not change stock');
    Inventory::adjustStock($pdo,$product,-2,'sale',null,null,'',$a);
    tenant_check(Inventory::item($pdo,$product,$a)['stock_quantity'] == 3, 'Owned stock adjustment succeeds');
    try { Inventory::adjustStock($pdo,$product,-4,'sale',null,null,'',$a); throw new LogicException('Negative stock accepted'); } catch (DomainException) { $count++; }
    tenant_check(Inventory::item($pdo,$product,$a)['stock_quantity'] == 3, 'Rejected oversell leaves stock unchanged');
    tenant_check(Inventory::stats($pdo,$b)['total_items'] == 0, 'Other owner stats exclude products');
    tenant_check(Billing::billingStats($pdo,$b)['total_invoices'] == 0, 'Other owner billing stats exclude invoices');
    echo "PASS $count cross-owner domain checks\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
