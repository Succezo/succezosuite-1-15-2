<?php
declare(strict_types=1);

/** Additive compatibility migration; run only from the explicit CLI upgrade. */
function upgrade_shop_schema(PDO $pdo): void
{
    $columns = [
        'products' => ['variants'=>'JSON NULL','attributes'=>'JSON NULL','views'=>'INT NOT NULL DEFAULT 0','allow_backorder'=>'TINYINT(1) NOT NULL DEFAULT 0','track_inventory'=>'TINYINT(1) NOT NULL DEFAULT 1','low_stock_threshold'=>'INT NOT NULL DEFAULT 5','meta_json'=>'JSON NULL'],
        'orders' => ['coupon_id'=>'VARCHAR(64) NULL','tax_rate'=>'DECIMAL(5,2) NOT NULL DEFAULT 0'],
    ];
    foreach ($columns as $table => $fields) {
        $existing = $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($fields as $field => $type) if (!in_array($field, $existing, true)) $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$field` $type");
    }
}
