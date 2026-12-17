<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/business-schema.php';
upgrade_business_schema(Database::getConnection());
echo "Business ownership and invoice capabilities are current.\n";
