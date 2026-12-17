<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../includes/functions.php';
if (getenv('BOOKME_TEST_DATABASE') !== DB_NAME || APP_ENV === 'production') throw new RuntimeException('Disposable database required');
$pdo=Database::getConnection();
$data=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
$id=$data['id'] ?? '';
if (!preg_match('/^auth-test-[a-f0-9]{16}$/D',$id)) throw new RuntimeException('Invalid fixture ID');
switch ($argv[1] ?? '') {
    case 'setup':
        $pdo->prepare('INSERT INTO notifications (id,admin_id,title,message) VALUES (?,?,?,?)')->execute([$id.'-notification',$id,'Private notification',$id.' private notification']);
        $pdo->prepare('INSERT INTO form_submissions (id,admin_id,name) VALUES (?,?,?)')->execute([$id.'-submission',$id,$id.' private submission']);
        $pdo->prepare('INSERT INTO customers (id,admin_id,name) VALUES (?,?,?)')->execute([$id.'-customer',$id,$id.' private customer']);
        $pdo->prepare('INSERT INTO products (id,admin_id,name,sku,barcode,selling_price,stock_quantity) VALUES (?,?,?,?,?,50,5)')->execute([$id.'-product',$id,$id.' private product',$id.'-sku',$id.'-barcode']);
        $pdo->prepare("INSERT INTO invoices (id,admin_id,created_by,invoice_number,customer_id,customer_name,items,total_amount,paid_amount,balance_amount,payment_status,public_token) VALUES (?,?,?,?,?,?,?,100,0,100,'pending',?)")
            ->execute([$id.'-invoice',$id,$id,$id.'-number',$id.'-customer',$id.' private customer',json_encode([['description'=>'Private line','quantity'=>1,'unit_price'=>100,'total'=>100]]),$data['token']]);
        if (isset($data['currency'])) {
            if (!in_array($data['currency'],['USD','INR'],true)) throw new RuntimeException('Invalid fixture currency');
            $pdo->prepare('UPDATE invoices SET currency=? WHERE id=?')->execute([$data['currency'],$id.'-invoice']);
            set_setting($pdo,'currency',$data['currency'],$id);
        }
        $pdo->prepare("INSERT INTO payment_transactions (id,admin_id,invoice_id,gateway,gateway_txn_id,amount,status) VALUES (?,?,?,'razorpay',?,100,'pending')")->execute([$id.'-attempt',$id,$id.'-invoice','order_'.$id]);
        break;
    case 'snapshot':
        $q=$pdo->prepare('SELECT name,stock_quantity FROM products WHERE id=?'); $q->execute([$id.'-product']); $product=$q->fetch();
        $q=$pdo->prepare('SELECT paid_amount FROM invoices WHERE id=?'); $q->execute([$id.'-invoice']);
        $paid=$q->fetchColumn();
        $q=$pdo->prepare('SELECT status FROM payment_transactions WHERE id=?'); $q->execute([$id.'-attempt']);
        $transactionStatus=$q->fetchColumn();
        $q=$pdo->prepare('SELECT COUNT(*) FROM payments WHERE invoice_id=?'); $q->execute([$id.'-invoice']);
        echo json_encode(['product'=>$product,'paid_amount'=>$paid,'transaction_status'=>$transactionStatus,'ledger_count'=>(int)$q->fetchColumn()]); exit;
    case 'cleanup':
        $pdo->prepare('DELETE FROM notifications WHERE admin_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM form_submissions WHERE admin_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM payment_transactions WHERE admin_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM payments WHERE invoice_id=?')->execute([$id.'-invoice']);
        $pdo->prepare('DELETE FROM inventory_movements WHERE product_id=?')->execute([$id.'-product']);
        $pdo->prepare('DELETE FROM invoices WHERE id=?')->execute([$id.'-invoice']);
        $pdo->prepare('DELETE FROM products WHERE id=?')->execute([$id.'-product']);
        $pdo->prepare('DELETE FROM customers WHERE id=?')->execute([$id.'-customer']);
        break;
    default: throw new RuntimeException('Unknown fixture action');
}
echo 'OK';
