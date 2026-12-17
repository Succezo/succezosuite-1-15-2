<?php
declare(strict_types=1);

function install_schema(PDO $pdo): void
{
    $sql = file_get_contents(dirname(__DIR__) . '/database/schema_current.sql');
    // The canonical schema contains DDL only, with no stored routines.
    foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) as $statement) {
        if (trim($statement) !== '') {
            try { $pdo->exec($statement); }
            catch (PDOException $exception) {
                preg_match('/CREATE TABLE IF NOT EXISTS `?(\w+)/', $statement, $table);
                throw new RuntimeException('Schema installation failed at ' . ($table[1] ?? 'statement') . ': ' . $exception->getMessage(), 0, $exception);
            }
        }
    }
    require_once __DIR__ . '/shop-schema.php';
    upgrade_shop_schema($pdo);
    require_once __DIR__ . '/business-schema.php';
    upgrade_business_schema($pdo);
}
