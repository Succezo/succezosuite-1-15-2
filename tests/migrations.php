<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/schema.php';
if (getenv('BOOKME_TEST_DATABASE') !== DB_NAME || APP_ENV !== 'test') throw new RuntimeException('Disposable test database required');
$server=Database::getConnection();
$name='bookme_migration_'.bin2hex(random_bytes(8));
if (!preg_match('/^bookme_migration_[a-f0-9]{16}$/D',$name)) throw new RuntimeException('Unsafe migration target');
$migration=null; $count=0;
function migration_check(bool $condition,string $label): void { global $count; if (!$condition) throw new RuntimeException($label); $count++; }
$server->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
try {
    $migration=new PDO('mysql:host='.DB_HOST.';port='.DB_PORT.';dbname='.$name.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    install_schema($migration);
    migration_check((int)$migration->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn()===144,'Clean installation creates all 144 canonical tables');
    migration_check(in_array('public_token',$migration->query('SHOW COLUMNS FROM invoices')->fetchAll(PDO::FETCH_COLUMN),true),'Fresh invoices support capabilities');
    migration_check(in_array('gateway_refund_id',$migration->query('SHOW COLUMNS FROM payment_refunds')->fetchAll(PDO::FETCH_COLUMN),true),'Fresh refunds support provider references');
    migration_check(in_array('tracking_id',$migration->query('SHOW COLUMNS FROM shipments')->fetchAll(PDO::FETCH_COLUMN),true),'Fresh shipments support adapter tracking identifiers');
    // Simulate the earlier schema only inside this database created by this test.
    $migration->exec('ALTER TABLE invoices DROP COLUMN public_token');
    $migration->exec('ALTER TABLE payment_refunds DROP COLUMN admin_id, DROP COLUMN gateway_refund_id');
    $migration->exec('ALTER TABLE shipments DROP COLUMN tracking_id');
    $migration->exec('ALTER TABLE gmail_contacts DROP COLUMN provider_account, DROP COLUMN company, MODIFY google_id VARCHAR(64) NULL, MODIFY phone VARCHAR(50) NULL');
    $migration->exec('ALTER TABLE outlook_contacts DROP COLUMN provider_account, MODIFY outlook_id VARCHAR(64) NULL, MODIFY microsoft_id VARCHAR(64) NULL, MODIFY phone VARCHAR(20) NULL');
    $migration->exec("INSERT INTO gmail_contacts (id,admin_id,google_id,name) VALUES ('legacy-google-contact','owner-a','people/legacy','Preserved legacy contact')");
    $migration->exec("INSERT INTO outlook_contacts (id,admin_id,outlook_id,first_name) VALUES ('legacy-ms-contact','owner-a','legacy-outlook','Preserved legacy contact')");
    foreach (['owner-a','owner-b'] as $id) $migration->prepare("INSERT INTO admins (id,email,name,password) VALUES (?,?,'Migration fixture','unused')")->execute([$id,$id.'@example.test']);
    $migration->exec("INSERT INTO invoices (id,created_by,total_amount,paid_amount,balance_amount) VALUES ('legacy-invoice','owner-a',125,25,100)");
    $migration->exec("INSERT INTO invoices (id,admin_id,created_by,total_amount) VALUES ('existing-owner','owner-b','owner-a',50)");
    $migration->exec("INSERT INTO products (id,created_by,name,stock_quantity) VALUES ('legacy-product','owner-a','Existing product',7)");
    $migration->exec("INSERT INTO customers (id,name,admin_id) VALUES ('ambiguous-customer','Ambiguous legacy record',NULL)");
    upgrade_business_schema($migration);
    $before=$migration->query("SELECT * FROM invoices WHERE id='legacy-invoice'")->fetch();
    migration_check($before['admin_id']==='owner-a','Unambiguous invoice creator supplies owner');
    migration_check((float)$before['total_amount']===125.0 && (float)$before['paid_amount']===25.0 && (float)$before['balance_amount']===100.0,'Upgrade preserves financial values');
    migration_check((bool)preg_match('/^[a-f0-9]{64}$/D',$before['public_token']),'Upgrade creates a random invoice capability');
    migration_check($migration->query("SELECT admin_id FROM invoices WHERE id='existing-owner'")->fetchColumn()==='owner-b','Explicit existing owner is never overwritten');
    migration_check($migration->query("SELECT admin_id FROM products WHERE id='legacy-product'")->fetchColumn()==='owner-a','Unambiguous product creator supplies owner');
    migration_check((int)$migration->query("SELECT stock_quantity FROM products WHERE id='legacy-product'")->fetchColumn()===7,'Upgrade preserves stock');
    migration_check($migration->query("SELECT admin_id FROM customers WHERE id='ambiguous-customer'")->fetchColumn()===null,'Ambiguous legacy ownership is never guessed');
    upgrade_business_schema($migration);
    migration_check($migration->query("SELECT public_token FROM invoices WHERE id='legacy-invoice'")->fetchColumn()===$before['public_token'],'Repeated migration preserves shared capability');
    migration_check(in_array('gateway_refund_id',$migration->query('SHOW COLUMNS FROM payment_refunds')->fetchAll(PDO::FETCH_COLUMN),true),'Legacy refunds upgrade idempotently');
    migration_check(in_array('tracking_id',$migration->query('SHOW COLUMNS FROM shipments')->fetchAll(PDO::FETCH_COLUMN),true),'Legacy shipment compatibility upgrade is idempotent');
    foreach (['gmail_contacts'=>'google_id','outlook_contacts'=>'outlook_id'] as $table=>$column) {
        $type=$migration->query("SHOW COLUMNS FROM `$table` LIKE '$column'")->fetch();
        migration_check($type['Type']==='varchar(512)','Provider identifiers expand without data loss');
        $row=$migration->query("SELECT * FROM `$table` LIMIT 1")->fetch();
        migration_check($row['provider_account']===null && $row['admin_id']==='owner-a','Legacy contact account associations are not guessed');
    }
    migration_check($migration->query("SELECT name FROM gmail_contacts WHERE id='legacy-google-contact'")->fetchColumn()==='Preserved legacy contact','Migration retains legacy contact data');
    echo "PASS $count clean-install and legacy migration checks\n";
} finally {
    $migration=null;
    $server->exec("DROP DATABASE `$name`");
}
