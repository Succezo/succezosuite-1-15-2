<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../includes/security.php';
if (APP_ENV !== 'test' || RATE_LIMIT_DIR === '') throw new RuntimeException('Isolated test rate storage required');
check_rate_limit($argv[1], 3, 60);
echo 'ALLOWED';
