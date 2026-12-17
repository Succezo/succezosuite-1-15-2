<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/payments/index.php';
if (getenv('BOOKME_TEST_DATABASE') !== DB_NAME || APP_ENV === 'production') throw new RuntimeException('Disposable database required');
final class PaymentProofFixture {
    public array $payment=[];
    public bool $fail=false;
    public function getPayment($id) {
        if ($this->fail) throw new RuntimeException('Simulated provider unavailable');
        return $this->payment;
    }
}
$pdo=Database::getConnection(); $pdo->beginTransaction(); $count=0;
function payment_check(bool $condition,string $name): void {
    global $count;
    if (!$condition) throw new RuntimeException($name);
    $count++;
}
try {
    $a=generate_token(); $b=generate_token(); $invoice=generate_token(); $attempt=generate_token();
    foreach ([$a,$b] as $id) $pdo->prepare("INSERT INTO admins (id,email,password,name,role) VALUES (?,?,'unused','Payment policy','admin')")->execute([$id,$id.'@example.test']);
    $pdo->prepare("INSERT INTO invoices (id,admin_id,invoice_number,total_amount,paid_amount,balance_amount,payment_status,currency) VALUES (?,?,?,100,0,100,'pending','INR')")->execute([$invoice,$a,$invoice]);
    $pdo->prepare("INSERT INTO payment_transactions (id,invoice_id,admin_id,gateway,gateway_txn_id,amount,currency,status) VALUES (?,?,?,'razorpay','order_fixture',100,'INR','pending')")->execute([$attempt,$invoice,$a]);
    $proof=new PaymentProofFixture();
    $valid=['id'=>'pay_fixture','order_id'=>'order_fixture','amount'=>10000,'currency'=>'INR','status'=>'captured'];
    $proof->payment=$valid;
    $pm=new PaymentManager($pdo,$a,['razorpay'=>$proof]);
    $other=new PaymentManager($pdo,$b,['razorpay'=>$proof]);
    try { $other->verifyPayment('razorpay',$attempt,'pay_fixture'); throw new LogicException('Unowned attempt accepted'); } catch (ResourceNotFound) { $count++; }
    foreach ([['status'=>'authorized'],['order_id'=>'order_other'],['amount'=>1],['currency'=>'USD'],['id'=>'pay_other'],['amount'=>'10000']] as $bad) {
        $proof->payment=array_replace($valid,$bad);
        try { $pm->verifyPayment('razorpay',$attempt,'pay_fixture'); throw new LogicException('Invalid provider proof accepted'); } catch (DomainException) { $count++; }
    }
    $proof->payment=$valid; $proof->fail=true;
    try { $pm->verifyPayment('razorpay',$attempt,'pay_fixture'); throw new LogicException('Provider failure accepted'); } catch (RuntimeException $e) { payment_check($e->getMessage()==='Simulated provider unavailable','Provider failure surfaces'); }
    $q=$pdo->prepare('SELECT paid_amount FROM invoices WHERE id=?'); $q->execute([$invoice]);
    payment_check((float)$q->fetchColumn()===0.0,'Rejected and unavailable proofs do not settle invoice');
    $proof->fail=false;
    payment_check($pm->verifyPayment('razorpay',$attempt,'pay_fixture')['success'],'Matching captured payment settles');
    payment_check($pm->verifyPayment('razorpay',$attempt,'pay_fixture')['duplicate'],'Repeated verified delivery is idempotent');
    $q=$pdo->prepare('SELECT paid_amount,balance_amount,payment_status FROM invoices WHERE id=?'); $q->execute([$invoice]); $saved=$q->fetch();
    payment_check((float)$saved['paid_amount']===100.0 && (float)$saved['balance_amount']===0.0 && $saved['payment_status']==='paid','Verified settlement has exact balance and state');
    foreach (['payments'=>'invoice_id','notifications'=>'admin_id'] as $table=>$field) {
        $q=$pdo->prepare("SELECT COUNT(*) FROM $table WHERE $field=?"); $q->execute([$field==='invoice_id' ? $invoice : $a]);
        payment_check((int)$q->fetchColumn()===1,'Exactly one '.$table.' row after repeated delivery');
    }
    $gateway=new RazorpayGateway('test-key','test-secret');
    payment_check(!$gateway->verifyWebhook('{}',hash_hmac('sha256','{}',''),''),'Empty webhook secret cannot authenticate events');
    payment_check($gateway->verifyWebhook('{}',hash_hmac('sha256','{}','regression-webhook-secret'),'regression-webhook-secret'),'Correct raw-body Razorpay signature accepted');
    payment_check(!$gateway->verifyWebhook('{"changed":true}',hash_hmac('sha256','{}','regression-webhook-secret'),'regression-webhook-secret'),'Tampered raw-body signature rejected');
    payment_check($pm->handleWebhookEvent('razorpay',['payload'=>['payment'=>['entity'=>['id'=>'pay_fixture','order_id'=>'order_fixture']]]])['duplicate'],'Repeated webhook uses the idempotent settlement service');
    $q=$pdo->prepare('SELECT payment_id,status FROM payment_transactions WHERE id=?'); $q->execute([$attempt]); $saved=$q->fetch();
    payment_check($saved['payment_id']==='pay_fixture' && $saved['status']==='completed','Saved transaction records verified provider payment');
    echo "PASS $count payment proof and settlement checks\n";
} finally { if ($pdo->inTransaction()) $pdo->rollBack(); }
