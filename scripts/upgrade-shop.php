<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/shop-schema.php';
upgrade_shop_schema(Database::getConnection());
echo "Shop compatibility columns are current.\n";
