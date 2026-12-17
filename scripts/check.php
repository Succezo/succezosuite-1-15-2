<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$failed = false;
if (PHP_VERSION_ID < 80500) { fwrite(STDERR, "PHP 8.5+ is required\n"); $failed = true; }
foreach (['pdo_mysql', 'mbstring', 'curl', 'fileinfo', 'openssl', 'dom', 'gd'] as $extension) {
    if (!extension_loaded($extension)) { fwrite(STDERR, "Missing extension: $extension\n"); $failed = true; }
}
$count = 0;
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__), FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if ($file->getExtension() !== 'php' || preg_match('#[\\/](vendor|node_modules|backups|cache)[\\/]#', $file->getPathname())) continue;
    $output = []; $status = 0;
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file->getPathname()) . ' 2>&1', $output, $status);
    if ($status !== 0) { fwrite(STDERR, implode("\n", $output) . "\n"); $failed = true; }
    $count++;
}
echo "PHP " . PHP_VERSION . ": checked $count PHP files\n";
exit($failed ? 1 : 0);
