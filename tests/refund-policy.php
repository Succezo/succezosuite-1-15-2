<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/payments/index.php';
require __DIR__ . '/../includes/billing.php';
if (getenv('BOOKME_TEST_DATABASE') !== DB_NAME || APP_ENV === 'production') throw new RuntimeException('Disposable database required');
final class RefundProviderFixture {
    public int $calls=0;
    public bool $timeout=false;
    public function refundPayment($paymentId,$amount,$receipt) {
        $this->calls++;
        if ($this->timeout) throw new RuntimeException('Simulated ambiguous provider timeout');
        return ['id'=>'rfnd_'.$receipt,'status'=>'processed','payment_id'=>$paymentId,'amount'=>(int)round($amount*100),'currency'=>'INR'];
    }
}
$pdo=Database::getConnection(); $a=generate_token(); $b=generate_token(); $invoice=generate_token(); $attempt=generate_token(); $payment=generate_token(); $count=0;
function refund_check(bool $condition,string $name): void { global $count; if (!$condition) throw new RuntimeException($name); $count++; }
try {
    foreach ([$a,$b] as $id) $pdo->prepare("INSERT INTO admins (id,email,password,name,role) VALUES (?,?,'unused','Refund policy','admin')")->execute([$id,$id.'@example.test']);
    $pdo->prepare("INSERT INTO invoices (id,admin_id,invoice_number,total_amount,paid_amount,balance_amount,payment_status,currency) VALUES (?,?,?,100,100,0,'paid','INR')")->execute([$invoice,$a,$invoice]);
    $pdo->prepare("INSERT INTO payment_transactions (id,invoice_id,admin_id,gateway,gateway_txn_id,payment_id,amount,currency,status) VALUES (?,?,?,'razorpay','order_fixture','pay_fixture',100,'INR','completed')")->execute([$attempt,$invoice,$a]);
    $pdo->prepare("INSERT INTO payments (id,invoice_id,admin_id,transaction_id,amount,currency,gateway,reference,status) VALUES (?,?,?,?,100,'INR','razorpay','pay_fixture','completed')")->execute([$payment,$invoice,$a,$attempt]);
    $provider=new RefundProviderFixture(); $pm=new PaymentManager($pdo,$a,['razorpay'=>$provider]); $other=new PaymentManager($pdo,$b,['razorpay'=>$provider]);
    try { $other->requestRefund('razorpay',$attempt,10,generate_token()); throw new LogicException('Cross-owner refund accepted'); } catch (ResourceNotFound) { $count++; }
    refund_check($provider->calls===0,'Cross-owner refund never reaches provider');
    try { $pm->requestRefund('razorpay',$attempt,101,generate_token()); throw new LogicException('Excess refund accepted'); } catch (DomainException) { $count++; }
    refund_check($provider->calls===0,'Excess refund never reaches provider');
    $provider->timeout=true; $unknownKey=generate_token();
    $unknown=$pm->requestRefund('razorpay',$attempt,30,$unknownKey);
    refund_check($unknown['status']==='pending' && $unknown['requires_reconciliation'],'Ambiguous timeout retains visible pending intent');
    refund_check($pm->requestRefund('razorpay',$attempt,30,$unknownKey)['duplicate'] && $provider->calls===1,'Retry of ambiguous refund never sends money twice');
    try { $pm->requestRefund('razorpay',$attempt,80,generate_token()); throw new LogicException('Reserved amount refunded twice'); } catch (DomainException) { $count++; }
    $provider->timeout=false; $key=generate_token();
    refund_check($pm->requestRefund('razorpay',$attempt,25,$key)['status']==='completed','Proved processed refund completes');
    refund_check($pm->requestRefund('razorpay',$attempt,25,$key)['duplicate'] && $provider->calls===2,'Completed refund retry is idempotent');
    try { $pm->requestRefund('razorpay',$attempt,20,$key); throw new LogicException('Idempotency key reused for different amount'); } catch (DomainException) { $count++; }
    $q=$pdo->prepare('SELECT paid_amount,balance_amount FROM invoices WHERE id=?'); $q->execute([$invoice]); $saved=$q->fetch();
    refund_check((float)$saved['paid_amount']===75.0 && (float)$saved['balance_amount']===25.0,'Refund reduces net collection once; unknown outcome does not change invoice');
    $stats=Billing::billingStats($pdo,$a);
    refund_check((float)$stats['by_currency']['INR']['monthly_gross']===100.0 && (float)$stats['by_currency']['INR']['monthly_refunded']===25.0 && (float)$stats['by_currency']['INR']['monthly_collected']===75.0,'Provider-proved refund appears once in net collections; unknown provider outcome remains excluded');
    echo "PASS $count refund ownership, reservation, timeout and idempotency checks\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    foreach (['payment_refunds'=>'admin_id','audit_log'=>'admin_id','payments'=>'admin_id','payment_transactions'=>'admin_id','invoices'=>'admin_id'] as $table=>$field) $pdo->prepare("DELETE FROM $table WHERE $field=?")->execute([$a]);
    foreach ([$a,$b] as $id) $pdo->prepare('DELETE FROM admins WHERE id=?')->execute([$id]);
}
