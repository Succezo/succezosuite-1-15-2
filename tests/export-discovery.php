<?php
// CLI harness for production policy; the example origin is never deployed or contacted.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SERVER['REQUEST_URI'] = $argv[1] ?? '/sitemap.xml';
$_SERVER['HTTP_HOST'] = 'booking.example.org';
require __DIR__ . '/../scripts/seo-endpoints.php';
