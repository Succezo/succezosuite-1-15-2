<?php
declare(strict_types=1);

/** Explicit additive upgrade; ambiguous legacy owners are never guessed. */
function upgrade_business_schema(PDO $pdo): void {
    upgrade_contact_schema($pdo);
    $shipmentFields = ['customer_id'=>'VARCHAR(64) NULL','courier'=>'VARCHAR(50) NULL','tracking_id'=>'VARCHAR(255) NULL','awb_number'=>'VARCHAR(255) NULL','origin'=>'VARCHAR(30) NULL','destination'=>'VARCHAR(30) NULL','declared_value'=>'DECIMAL(12,2) DEFAULT 0','cod_amount'=>'DECIMAL(12,2) DEFAULT 0','tracking_url'=>'TEXT NULL','last_tracked_at'=>'DATETIME NULL','cancelled_at'=>'DATETIME NULL'];
    $shipmentColumns = $pdo->query('SHOW COLUMNS FROM shipments')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($shipmentFields as $column=>$definition) if (!in_array($column,$shipmentColumns,true)) $pdo->exec("ALTER TABLE shipments ADD COLUMN `$column` $definition");
    $pdo->exec('UPDATE shipments SET tracking_id=tracking_number WHERE tracking_id IS NULL AND tracking_number IS NOT NULL');
    $pdo->exec('UPDATE shipments SET courier=carrier WHERE courier IS NULL AND carrier IS NOT NULL');
    $pdo->exec('UPDATE shipments s JOIN invoices i ON i.id=s.invoice_id SET s.admin_id=i.admin_id WHERE s.admin_id IS NULL AND i.admin_id IS NOT NULL');
    $refundColumns = $pdo->query('SHOW COLUMNS FROM payment_refunds')->fetchAll(PDO::FETCH_COLUMN);
    foreach (['admin_id'=>'VARCHAR(64) NULL','gateway_refund_id'=>'VARCHAR(100) NULL'] as $column=>$definition) {
        if (!in_array($column,$refundColumns,true)) $pdo->exec("ALTER TABLE payment_refunds ADD COLUMN `$column` $definition");
    }
    $columns = $pdo->query('SHOW COLUMNS FROM invoices')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('public_token', $columns, true)) {
        $pdo->exec('ALTER TABLE invoices ADD COLUMN public_token VARCHAR(64) NULL, ADD UNIQUE INDEX uq_invoice_public_token (public_token)');
    }
    foreach (['invoices','products'] as $table) {
        $pdo->exec("UPDATE `$table` r JOIN admins a ON a.id=r.created_by SET r.admin_id=a.id WHERE r.admin_id IS NULL AND a.deleted_at IS NULL");
    }
    $ids = $pdo->query("SELECT id FROM invoices WHERE public_token IS NULL OR public_token=''")->fetchAll(PDO::FETCH_COLUMN);
    $update = $pdo->prepare("UPDATE invoices SET public_token=? WHERE id=? AND (public_token IS NULL OR public_token='')");
    foreach ($ids as $id) $update->execute([bin2hex(random_bytes(32)), $id]);
}

/** Expand provider identifiers without rewriting or guessing existing account associations. */
function upgrade_contact_schema(PDO $pdo): void {
    foreach (['gmail_contacts'=>['google_id'=>512,'phone'=>255],'outlook_contacts'=>['outlook_id'=>512,'microsoft_id'=>512,'phone'=>255]] as $table=>$widths) {
        $columns = $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
        $extra = ['provider_account'=>'VARCHAR(255) NULL'];
        if ($table === 'gmail_contacts') $extra['company'] = 'VARCHAR(255) NULL';
        foreach ($extra as $column=>$definition) if (!isset($columns[$column])) $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        foreach ($widths as $column=>$width) {
            if (!isset($columns[$column])) $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` VARCHAR($width) NULL");
            elseif (preg_match('/^varchar\((\d+)\)$/i',$columns[$column]['Type'],$match) && (int)$match[1]<$width) $pdo->exec("ALTER TABLE `$table` MODIFY COLUMN `$column` VARCHAR($width) NULL");
        }
    }
}
