<?php
declare(strict_types=1);

/**
 * SuccezoSuite — Configuration (PHP 8.3+)
 * Single source of truth for all app settings.
 * Version: 2.0.0
 */

require_once __DIR__ . '/environment.php';
require_once __DIR__ . '/../includes/appearance.php';
require_once __DIR__ . '/../includes/branding.php';
// Render templates before committing headers (metadata and error statuses are set during rendering).
if (PHP_SAPI !== 'cli' && ob_get_level() === 0) ob_start('appearance_document');
date_default_timezone_set(APP_TIMEZONE);

// ─── Session Management (PHP 8.3 hardened) ───────────────────────────
if (session_status() === PHP_SESSION_NONE && !defined('BOOKME_STATELESS')) {
    if (SESSION_SAVE_PATH !== '') {
        if (!is_dir(SESSION_SAVE_PATH) && !mkdir(SESSION_SAVE_PATH, 0700, true) && !is_dir(SESSION_SAVE_PATH)) throw new RuntimeException('Session storage unavailable');
        session_save_path(SESSION_SAVE_PATH);
    }
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
           || (in_array($_SERVER['REMOTE_ADDR'] ?? '', array_filter(array_map('trim', explode(',', TRUSTED_PROXIES))), true) && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    $cookieParams = [
        'lifetime' => 0,          // Session cookie (browser session only)
        'path'     => '/',
        'domain'   => '',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ];

    session_set_cookie_params($cookieParams);
    session_name('BOOKMESESSID');

    // PHP 8.3: strict_mode is now default but we enforce explicitly
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');

    session_start();

    // Rotate on authentication; rotating here breaks concurrent browser requests.
    $_SESSION['initiated'] = true;
}

// ─── Application Constants (PHP 8.3 readonly pattern) ────────────────
final class AppConfig
{
    public const APP_NAME    = 'SuccezoSuite';
    public const APP_VERSION = '1.15.2'; // Feature release: UX stability + flow customization + branding depth
    public const CURRENCY    = '$';

    public const ROOT_PATH  = __DIR__ . '/..';
    public const UPLOAD_PATH = ROOT_PATH . '/uploads';
    public const BACKUP_PATH = ROOT_PATH . '/backups';
    public const CACHE_PATH  = ROOT_PATH . '/cache';
    public const DATA_PATH   = ROOT_PATH . '/data';

    public const ALLOWED_IMAGE_TYPES = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];
    public const ALLOWED_DOC_TYPES   = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt'];
    public const MAX_UPLOAD_SIZE     = 10 * 1024 * 1024; // 10MB
    public const MAX_IMAGE_SIZE      = 5 * 1024 * 1024;  // 5MB

    public const DEFAULT_TIMEZONE   = 'UTC';
    public const DEFAULT_LANGUAGE   = 'en';
    public const SUPPORTED_LANGUAGES = ['en', 'es', 'fr', 'de', 'pt', 'hi', 'ar'];

    public const RATE_LIMIT_WINDOW    = 60;  // seconds
    public const RATE_LIMIT_MAX_REQ   = 30;  // requests per window
    public const BOOKING_ADVANCE_HOURS = 2;   // min hours before booking

    public static function baseUrl(): string
    {
        $scheme = match (true) {
            (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') => 'https',
            (in_array($_SERVER['REMOTE_ADDR'] ?? '', array_filter(array_map('trim', explode(',', TRUSTED_PROXIES))), true) && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') => 'https',
            default => 'http',
        };

        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        if (!preg_match('/^(?:[a-z0-9.-]+|\[[a-f0-9:]+\])(?::[0-9]{1,5})?$/iD', $host)) $host = 'localhost';
        return $scheme . '://' . strtolower($host);
    }

    public static function isHttps(): bool
    {
        return str_starts_with(self::baseUrl(), 'https');
    }
}

// Compatibility constants used by the existing routes and installer.
foreach (['APP_VERSION', 'ROOT_PATH', 'UPLOAD_PATH', 'BACKUP_PATH', 'CACHE_PATH',
          'DATA_PATH', 'CURRENCY', 'MAX_UPLOAD_SIZE', 'ALLOWED_IMAGE_TYPES', 'ALLOWED_DOC_TYPES'] as $key) {
    if (!defined($key)) define($key, constant(AppConfig::class . '::' . $key));
}
require_once __DIR__ . '/../includes/seo.php';
if (!defined('BASE_URL')) define('BASE_URL', Seo::origin());
if (!defined('API_BASE')) define('API_BASE', '/api');
if (!defined('ITEMS_PER_PAGE')) define('ITEMS_PER_PAGE', 20);
if (!defined('CSRF_TOKEN_NAME')) define('CSRF_TOKEN_NAME', 'csrf_token');

// Ensure dirs exist
foreach ([AppConfig::UPLOAD_PATH, AppConfig::BACKUP_PATH, AppConfig::CACHE_PATH, AppConfig::DATA_PATH] as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, recursive: true);
    }
}

// ─── Error Reporting ─────────────────────────────────────────────────
$debugMode = APP_DEBUG || file_exists(AppConfig::ROOT_PATH . '/.debug');

if ($debugMode) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', AppConfig::CACHE_PATH . '/php_errors.log');
}

// ─── Database Class (PHP 8.3 typed properties, constructor promotion) ─
final class Database
{
    private static ?PDO $instance = null;
    private static bool $connected = false;

    public static function getConnection(): ?PDO
    {
        if (self::$instance !== null && self::$connected) {
            return self::$instance;
        }

        if (!defined('DB_HOST')) {
            return null;
        }

        try {
            $port = defined('DB_PORT') ? DB_PORT : 3306;
            $dsn = 'mysql:host=' . DB_HOST . ';port=' . $port . ';dbname=' . DB_NAME . ';charset=utf8mb4';

            self::$instance = new PDO(
                dsn: $dsn,
                username: DB_USER,
                password: DB_PASS,
                options: [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                    PDO::ATTR_PERSISTENT         => false,
                    Pdo\Mysql::ATTR_INIT_COMMAND => 'SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci',
                ]
            );

            // 1.15.1: align the database session clock with the app clock.
            // Cron and reporting use MySQL NOW()/CURDATE(); without this they
            // follow the DB server's timezone, not APP_TIMEZONE. An offset
            // (not a named zone) works without the MySQL timezone tables,
            // and a failure here must never break the connection.
            try {
                if (defined('APP_TIMEZONE')) {
                    $tz = new DateTimeZone(APP_TIMEZONE);
                    $off = (new DateTimeImmutable('now', $tz))->format('P');
                    if (preg_match('/^[+-]\d{2}:\d{2}$/D', $off)) self::$instance->exec("SET time_zone = '$off'");
                }
            } catch (Throwable) {}
            self::$connected = true;
            return self::$instance;

        } catch (PDOException $e) {
            error_log('DB connection failed: ' . $e->getMessage());
            self::$instance  = null;
            self::$connected = false;

            if (PHP_SAPI === 'cli') throw $e;
            http_response_code(503);
            header('Retry-After: 60');
            if (str_starts_with($_SERVER['REQUEST_URI'] ?? '', '/api/')) {
                header('Content-Type: application/json');
                exit('{"error":"Service temporarily unavailable."}');
            }
            exit('<!DOCTYPE html><html lang="en"><head><title>Service temporarily unavailable</title><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><main><h1>Service temporarily unavailable</h1><p>Please try again shortly.</p></main></body></html>');
        }
    }

    public static function disconnect(): void
    {
        self::$instance  = null;
        self::$connected = false;
    }
}

if (PHP_SAPI !== 'cli') require_once __DIR__ . '/../includes/response-monitor.php';

// ─── Security Headers (PHP 8.3 nonce support ready) ──────────────────
if (php_sapi_name() !== 'cli' && !headers_sent()) {
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: private, no-store');
    $publicSeoRoute = preg_match('#^/(?:$|index\.php$|p/|page/|shop(?:[/?]|$)|public/(?:index\.php|page\.php|p/))#i', $_SERVER['REQUEST_URI'] ?? '/');
    if (!$publicSeoRoute && FORCE_HTTPS && !Seo::local() && str_starts_with(Seo::origin(), 'https://') && !AppConfig::isHttps()) {
        $requestPath = '/' . ltrim($_SERVER['REQUEST_URI'] ?? '/', '/');
        header('Location: ' . Seo::origin() . $requestPath, true, 301);
        exit;
    }
    if (FORCE_HTTPS && !Seo::local() && AppConfig::isHttps()) header('Strict-Transport-Security: max-age=31536000');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    header('Cross-Origin-Opener-Policy: same-origin');

    $cspDirectives = [
        'default-src'     => "'self'",
        'script-src'      => "'self' 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net https://cdn.tailwindcss.com",
        'style-src'       => "'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://fonts.googleapis.com",
        'font-src'        => "'self' https://fonts.gstatic.com https://cdnjs.cloudflare.com data:",
        'img-src'         => "'self' data: blob: https:",
        'connect-src'     => "'self'",
        'frame-src'       => 'https://meet.google.com https://*.zoom.us https://wa.me',
        'base-uri'        => "'self'",
        'form-action'     => "'self'",
    ];
    // Chromium checks the complete redirect chain of a submitted OAuth form.
    $oauthCspProvider='';
    $cspRequestPath=parse_url($_SERVER['REQUEST_URI'] ?? '/',PHP_URL_PATH);
    if (in_array($cspRequestPath,['/admin.php','/admin'],true) && in_array($_GET['view'] ?? '',['google','microsoft'],true)) $oauthCspProvider=$_GET['view'];
    elseif (preg_match('#^/api/(google|microsoft)/auth(?:\.php)?/?$#',(string)$cspRequestPath,$oauthCspMatch)) $oauthCspProvider=$oauthCspMatch[1];
    if ($oauthCspProvider!=='') $cspDirectives['form-action'].=$oauthCspProvider==='google' ? ' https://accounts.google.com' : ' https://login.microsoftonline.com';
    if (preg_match('/^G-[A-Z0-9]+$/D', GA_MEASUREMENT_ID)) {
        $cspDirectives['script-src'] .= ' https://www.googletagmanager.com';
        $cspDirectives['connect-src'] .= ' https://www.google-analytics.com https://region1.google-analytics.com';
        $cspDirectives['img-src'] .= ' https://www.google-analytics.com';
    }
    if (AppConfig::isHttps()) $cspDirectives['upgrade-insecure-requests'] = '';

    header('Content-Security-Policy: ' . implode('; ', array_map(
        static fn (string $directive, string $value) => "$directive $value",
        array_keys($cspDirectives),
        $cspDirectives
    )));
}
