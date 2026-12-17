<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../includes/pos.php';
if (getenv('BOOKME_TEST_DATABASE') !== DB_NAME || APP_ENV === 'production') throw new RuntimeException('Disposable database required');
$pdo = Database::getConnection();
$pdo->beginTransaction();
$checks = 0;
function pos_check(bool $ok, string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    $checks++;
}
try {
    $a = generate_token(); $b = generate_token();
    $stmt = $pdo->prepare("INSERT INTO admins (id,email,name,password,role) VALUES (?,?,'POS access fixture',?,'admin')");
    foreach ([$a,$b] as $id) $stmt->execute([$id,$id.'@example.test',password_hash('Fixture-password-94381',PASSWORD_DEFAULT)]);
    $product = Inventory::create($pdo,['name'=>'POS private product','selling_price'=>25,'stock_quantity'=>5],$a);
    $invoice = POS::checkout($pdo,[['id'=>$product,'quantity'=>2]],'cash',$a);
    $savedInvoice = Billing::getInvoice($pdo,$invoice['id'],$a);
    $transaction = (string)$savedInvoice['transaction_id'];
    pos_check(POS::getTransaction($pdo,$transaction,$b) === false,'Another business can read a POS receipt');
    $sale = POS::getTransaction($pdo,$transaction,$a);
    pos_check($sale && count($sale['items']) === 1 && $sale['invoice']['id'] === $invoice['id'],'Owner receipt includes the persisted items and invoice');
    pos_check(!in_array($transaction,array_column(POS::getSales($pdo,[],$b),'id'),true),'Another business can list the sale');
    pos_check(!in_array($transaction,array_column(POS::getSales($pdo,['user_id'=>$a],$b),'id'),true),'A user filter can override the business boundary');
    $session = POS::getSession($pdo,$a);
    pos_check($session['admin_id'] === $a && $session['user_id'] === $a,'Session records its owner');
    pos_check((float)$session['total_sales'] === 50.0 && (int)$session['total_transactions'] === 1 && (int)$session['total_orders'] === 2,'Checkout updates session totals exactly once');
    pos_check(POS::getSession($pdo,$a)['id'] === $session['id'],'Repeated session lookup reuses the open session');
    try { POS::closeSession($pdo,$session['id'],50,'Foreign close',$b); throw new LogicException('Another owner closed the session'); } catch (ResourceNotFound) { $checks++; }
    try { POS::closeSession($pdo,$session['id'],-1,'Invalid closing cash',$a); throw new LogicException('Negative cash accepted'); } catch (InvalidArgumentException) { $checks++; }
    pos_check(POS::closeSession($pdo,$session['id'],50,'Closed by owner',$a),'Owner can close the session');
    pos_check(!POS::closeSession($pdo,$session['id'],999,'Repeated close',$a),'Repeated close cannot replace closing cash');
    $stmt = $pdo->prepare('SELECT closing_cash FROM pos_sessions WHERE id=?'); $stmt->execute([$session['id']]);
    pos_check((float)$stmt->fetchColumn() === 50.0,'Closing cash remains immutable after closure');
    pos_check(POS::getSession($pdo,$a)['id'] !== $session['id'],'A closed session is not reused');
    echo "PASS $checks POS session, receipt and report isolation checks\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
