<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
// Reserved example origin is a unit-test fixture, never application configuration.
putenv('APP_URL=https://booking.example.org');
putenv('APP_ENV=production');
putenv('TRUSTED_PROXIES=192.0.2.10');
$_SERVER['HTTP_HOST']='booking.example.org';
$_SERVER['REMOTE_ADDR']='192.0.2.11';
$_SERVER['HTTP_X_FORWARDED_PROTO']='https';
require __DIR__ . '/../config/config.php';
function check_policy(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
check_policy(!AppConfig::isHttps(), 'Do not trust a spoofed forwarded header');
$_SERVER['REMOTE_ADDR']='192.0.2.10';
check_policy(AppConfig::isHttps(), 'Honor an explicitly trusted reverse proxy');
check_policy(Seo::indexable(), 'Production public origins must be indexable');
$html=Seo::head('Appointment services | BookMe','Schedule appointment services.','/p/services');
check_policy(str_contains($html,'index, follow') && !str_contains($html,'noindex'), 'Production index directives');
check_policy(substr_count($html,'rel="canonical"')===1 && str_contains($html,'https://booking.example.org/p/services'), 'Single trusted HTTPS canonical');
check_policy(!str_contains($html,'yourdomain.com'),'No placeholder domains');
check_policy(Seo::foreground('#ffffff')==='#111827' && Seo::foreground('#000000')==='#ffffff','Accessible brand foreground');
echo "PASS production indexation, HTTPS canonical, proxy trust and accessible foreground\n";
