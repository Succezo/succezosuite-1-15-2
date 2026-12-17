<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../includes/billing.php';
if (APP_ENV !== 'test' || getenv('BOOKME_TEST_DATABASE') !== DB_NAME) throw new RuntimeException('Disposable database required');
$owner=$argv[2] ?? '';
if (!preg_match('/^auth-test-[a-f0-9]{16}$/D',$owner)) throw new RuntimeException('Invalid fixture owner');
$pdo=Database::getConnection();
switch ($argv[1] ?? '') {
    case 'setup':
        $pdo->prepare("INSERT INTO admins (id,email,name,password,role) VALUES (?,?,'Billing concurrency','unused','admin')")->execute([$owner,$owner.'@example.test']);
        $invoice=Billing::createInvoice($pdo,['items'=>[['description'=>'Concurrent payment','unit_price'=>100]],'currency'=>'INR'],$owner);
        echo $invoice['id'];
        break;
    case 'worker':
        echo "READY\n"; flush();
        if (trim((string)fgets(STDIN)) !== 'go') throw new RuntimeException('Barrier required');
        try { Billing::updatePayment($pdo,$argv[3],$argv[4],'cash',$owner,$argv[5]); echo 'accepted'; }
        catch (InvalidArgumentException $error) { echo 'rejected'; }
        break;
    case 'snapshot':
        $q=$pdo->prepare('SELECT i.paid_amount, i.balance_amount, (SELECT COUNT(*) FROM payments p WHERE p.invoice_id=i.id) ledger_count FROM invoices i WHERE i.admin_id=?');
        $q->execute([$owner]); echo json_encode($q->fetch());
        break;
    case 'cleanup':
        foreach (['payments','invoices','audit_log'] as $table) $pdo->prepare("DELETE FROM $table WHERE admin_id=?")->execute([$owner]);
        $pdo->prepare('DELETE FROM admins WHERE id=?')->execute([$owner]);
        break;
    default: throw new RuntimeException('Unknown fixture action');
}
