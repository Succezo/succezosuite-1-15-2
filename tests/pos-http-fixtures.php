<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../includes/functions.php';
if (APP_ENV !== 'test' || getenv('BOOKME_TEST_DATABASE') !== DB_NAME) throw new RuntimeException('Disposable database required');
$owner = $argv[2] ?? '';
if (!preg_match('/^auth-test-[a-f0-9]{16}$/D',$owner)) throw new RuntimeException('Invalid fixture owner');
$pdo = Database::getConnection();
switch ($argv[1] ?? '') {
    case 'setup':
        $pdo->prepare('INSERT INTO products (id,admin_id,name,sku,selling_price,stock_quantity,tax_rate) VALUES (?,?,?,?,25,5,10)')
            ->execute([$owner.'-product',$owner,'POS HTTP '.$owner,$owner.'-sku']);
        break;
    case 'stock':
        $pdo->prepare('UPDATE products SET stock_quantity=0 WHERE id=?')->execute([$owner.'-product']);
        break;
    case 'snapshot':
        $stmt = $pdo->prepare('SELECT stock_quantity FROM products WHERE id=?'); $stmt->execute([$owner.'-product']);
        $stock = $stmt->fetchColumn();
        $stmt = $pdo->prepare('SELECT total_amount,paid_amount FROM invoices WHERE admin_id=? ORDER BY created_at,id'); $stmt->execute([$owner]);
        echo json_encode(['stock'=>(int)$stock,'invoices'=>$stmt->fetchAll()]);
        break;
    case 'cleanup':
        $pdo->prepare('DELETE ti FROM pos_transaction_items ti JOIN pos_transactions t ON t.id=ti.transaction_id WHERE t.admin_id=?')->execute([$owner]);
        foreach (['payments','invoices','pos_transactions','pos_sessions','inventory_movements','products'] as $table) $pdo->prepare("DELETE FROM `$table` WHERE admin_id=?")->execute([$owner]);
        break;
    default: throw new RuntimeException('Unknown fixture action');
}
