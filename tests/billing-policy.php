<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../includes/billing.php';
if (APP_ENV !== 'test' || getenv('BOOKME_TEST_DATABASE') !== DB_NAME) throw new RuntimeException('Disposable database required');
$pdo=Database::getConnection(); $pdo->beginTransaction(); $checks=0;
function billing_check(bool $ok,string $message): void { global $checks; if (!$ok) throw new RuntimeException($message); $checks++; }
try {
    $a=generate_token(); $b=generate_token();
    foreach ([$a,$b] as $owner) $pdo->prepare("INSERT INTO admins (id,email,name,password,role) VALUES (?,?,'Billing regression','unused','admin')")->execute([$owner,$owner.'@example.test']);
    set_setting($pdo,'currency','INR',$a);
    $invoice=Billing::createInvoice($pdo,['items'=>[['description'=>'Service','quantity'=>1,'unit_price'=>100]],'paid_amount'=>10],$a);
    $saved=Billing::getInvoice($pdo,$invoice['id'],$a);
    billing_check($saved['currency']==='INR','Invoice must retain the business currency');
    $q=$pdo->prepare('SELECT currency FROM payments WHERE invoice_id=?'); $q->execute([$invoice['id']]);
    billing_check($q->fetchColumn()==='INR','Initial payment must use the invoice currency');
    $key=generate_token();
    Billing::updatePayment($pdo,$invoice['id'],30,'cash',$a,$key);
    Billing::updatePayment($pdo,$invoice['id'],30,'cash',$a,$key);
    billing_check((float)Billing::getInvoice($pdo,$invoice['id'],$a)['paid_amount']===40.0,'Repeated payment key changes the balance once');
    $q=$pdo->prepare('SELECT COUNT(*) FROM payments WHERE invoice_id=?'); $q->execute([$invoice['id']]);
    billing_check((int)$q->fetchColumn()===2,'Retry creates no duplicate ledger entry');
    foreach ([[31,'cash'],[30,'card']] as [$amount,$method]) {
        try { Billing::updatePayment($pdo,$invoice['id'],$amount,$method,$a,$key); throw new LogicException('Changed request reused key'); } catch (DomainException) { $checks++; }
    }
    $second=Billing::createInvoice($pdo,['items'=>[['description'=>'Other invoice','unit_price'=>100]]],$a);
    try { Billing::updatePayment($pdo,$second['id'],30,'cash',$a,$key); throw new LogicException('Key reused on different invoice'); } catch (DomainException) { $checks++; }
    billing_check((float)Billing::getInvoice($pdo,$second['id'],$a)['paid_amount']===0.0,'Conflicting key leaves other invoice unchanged');
    foreach ([0,-1,'1.001','NaN'] as $amount) {
        try { Billing::updatePayment($pdo,$invoice['id'],$amount,'cash',$a,generate_token()); throw new LogicException('Invalid amount accepted'); } catch (InvalidArgumentException) { $checks++; }
    }
    try { Billing::updatePayment($pdo,$invoice['id'],10,'cash',$b,generate_token()); throw new LogicException('Other business recorded payment'); } catch (ResourceNotFound) { $checks++; }
    Billing::updatePayment($pdo,$invoice['id'],60,'cash',$a,'final-payment-request-94821');
    billing_check(Billing::updatePayment($pdo,$invoice['id'],60,'cash',$a,'final-payment-request-94821')===true,'Retry of final payment succeeds after invoice closes');
    $q=$pdo->prepare('SELECT id,currency FROM payments WHERE invoice_id=? AND amount=60'); $q->execute([$invoice['id']]); $payment=$q->fetch();
    billing_check($payment['currency']==='INR','Later payment retains the invoice currency');
    $pdo->prepare("INSERT INTO payment_refunds (id,admin_id,payment_id,amount,status,processed_at) VALUES (?,?,?,25,'completed',NOW())")->execute([generate_token(),$a,$payment['id']]);
    $pdo->prepare("UPDATE invoices SET paid_amount=75,balance_amount=25,payment_status='partial' WHERE id=?")->execute([$invoice['id']]);
    $pdo->prepare("INSERT INTO payment_refunds (id,admin_id,payment_id,amount,status) VALUES (?,?,?,10,'pending')")->execute([generate_token(),$a,$payment['id']]);
    $pdo->prepare("INSERT INTO payment_refunds (id,admin_id,payment_id,amount,status,processed_at) VALUES (?,?,?,9,'completed',NOW())")->execute([generate_token(),$b,$payment['id']]);
    $pdo->prepare("INSERT INTO payments (id,admin_id,invoice_id,amount,method,currency,status) VALUES (?,?,?,500,'cash','INR','pending')")->execute([generate_token(),$a,$invoice['id']]);
    $usd=Billing::createInvoice($pdo,['currency'=>'USD','items'=>[['description'=>'USD service','unit_price'=>50]],'paid_amount'=>50],$a);
    $stats=Billing::billingStats($pdo,$a);
    billing_check((float)$stats['monthly_gross']===100.0 && (float)$stats['monthly_refunded']===25.0 && (float)$stats['monthly_collected']===75.0,'Net collection excludes pending payments/refunds and foreign-owner refunds');
    billing_check((float)$stats['by_currency']['USD']['monthly_collected']===50.0,'Different currencies are never added together');
    billing_check((float)$stats['total_receivable']===125.0,'Receivables use the configured currency');
    billing_check((float)Billing::billingStats($pdo,$b)['monthly_collected']===0.0,'Other business collection stays isolated');
    $pdo->prepare("INSERT INTO payments (id,admin_id,invoice_id,amount,method,currency,status) VALUES (?,?,?,7,'cash','USD','completed')")->execute([generate_token(),$a,$invoice['id']]);
    $stats=Billing::billingStats($pdo,$a);
    billing_check($stats['reconciliation_required']===1 && (float)$stats['monthly_collected']===75.0,'Mismatched legacy currency is flagged instead of silently converted');
    $beforeFailure=Billing::getInvoice($pdo,$second['id'],$a);
    // A session-local temporary table injects an audit failure without changing the real schema.
    $pdo->exec('CREATE TEMPORARY TABLE audit_log (id VARCHAR(64) PRIMARY KEY)');
    try {
        try { Billing::updatePayment($pdo,$second['id'],20,'cash',$a,generate_token()); throw new LogicException('Audit failure was ignored'); }
        catch (PDOException $error) { billing_check($error->getCode()==='42S22','Failure probe reaches the audit write'); }
    } finally { $pdo->exec('DROP TEMPORARY TABLE audit_log'); }
    billing_check(Billing::getInvoice($pdo,$second['id'],$a)['paid_amount']===$beforeFailure['paid_amount'],'Nested transaction failure rolls back both payment and invoice updates');
    $q=$pdo->prepare('SELECT COUNT(*) FROM payments WHERE invoice_id=?'); $q->execute([$second['id']]);
    billing_check((int)$q->fetchColumn()===0 && $pdo->inTransaction(),'Audit failure leaves no ledger entry and preserves caller transaction');
    echo "PASS $checks billing currency, idempotency and net collection checks\n";
} finally { if ($pdo->inTransaction()) $pdo->rollBack(); }
