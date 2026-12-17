<?php
/**
 * SuccezoSuite — Shared Hosting Compatibility Layer
 * Detects environment, optimizes for low-resource hosting, manages polyfills.
 */

if (!defined('APP_START')) define('APP_START', microtime(true));

class Env {
    private static $cache = [];

    /** Detect hosting environment */
    public static function type() {
        if (self::$cache['type'] ?? null) return self::$cache['type'];
        $h = strtolower($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '');
        $signature = $_SERVER['SERVER_SIGNATURE'] ?? '';
        if (strpos($h, 'localhost') !== false || strpos($h, '127.0.0.1') !== false) return self::$cache['type'] = 'local';
        if (preg_match('/cpanel|whm|bluehost|hostgator|godaddy|namecheap|dreamhost|siteground|a2 hosting|ionos|hostinger/i', $signature)) return self::$cache['type'] = 'shared';
        if (getenv('KUBERNETES_SERVICE_HOST') || file_exists('/.dockerenv')) return self::$cache['type'] = 'cloud';
        return self::$cache['type'] = 'vps';
    }

    /** Check if a function/extension exists */
    public static function has($what) {
        switch ($what) {
            case 'pdo_mysql': return extension_loaded('pdo_mysql');
            case 'mysqli': return extension_loaded('mysqli');
            case 'mbstring': return extension_loaded('mbstring');
            case 'gd': return extension_loaded('gd');
            case 'curl': return function_exists('curl_init') || extension_loaded('curl');
            case 'openssl': return extension_loaded('openssl');
            case 'zip': return extension_loaded('zip');
            case 'json': return function_exists('json_encode');
            case 'fileinfo': return extension_loaded('fileinfo');
            case 'intl': return extension_loaded('intl');
            case 'iconv': return function_exists('iconv');
            default: return false;
        }
    }

    /** Safe function: detect fopen wrappers */
    public static function fs_supports($feature) {
        $wrappers = stream_get_wrappers();
        if ($feature === 'zip') return in_array('zip', $wrappers);
        if ($feature === 'phar') return in_array('phar', $wrappers);
        return true;
    }

    /** Hostname */
    public static function hostname() {
        $proto = self::isHttps() ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost';
        return "$proto://$host";
    }

    /** Detect HTTPS behind proxy/CDN */
    public static function isHttps() {
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
        if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') return true;
        if (!empty($_SERVER['HTTP_CF_VISITOR'])) {
            $d = json_decode($_SERVER['HTTP_CF_VISITOR'], true);
            if (($d['scheme'] ?? '') === 'https') return true;
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && $_SERVER['HTTP_X_FORWARDED_SSL'] === 'on') return true;
        return false;
    }

    /** Disk free bytes */
    public static function diskFree() {
        $p = dirname(__DIR__);
        return @disk_free_space($p) ?: 0;
    }

    /** Memory limit in MB */
    public static function memoryLimit() {
        $l = ini_get('memory_limit');
        if ($l === '-1') return 9999;
        return (int)$l;
    }

    /** Detect cPanel */
    public static function isCpanel() {
        return isset($_SERVER['CPANEL']) || isset($_ENV['CPANEL']) || file_exists('/usr/local/cpanel');
    }

    /** File-based cache (works on all shared hosts) */
    public static function cache($key, $ttl = 60, $callable = null) {
        $dir = dirname(__DIR__) . '/cache';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $file = $dir . '/' . md5($key) . '.cache';
        if (file_exists($file) && (time() - filemtime($file)) < $ttl) {
            $data = @file_get_contents($file);
            if ($data !== false) {
                $d = json_decode($data, true);
                if (is_array($d)) return $d;
            }
        }
        if ($callable === null) return null;
        $value = $callable();
        @file_put_contents($file, json_encode($value));
        return $value;
    }

    public static function cacheClear($prefix = '') {
        $dir = dirname(__DIR__) . '/cache';
        if (!is_dir($dir)) return;
        foreach (glob($dir . '/' . ($prefix ? md5($prefix) . '*' : '*') . '.cache') as $f) @unlink($f);
    }

    /** Safe file upload handler — works around shared hosting limits */
    public static function safeUpload($field, $allowed = [], $maxSize = 0) {
        require_once __DIR__ . '/media.php';
        return upload_file($_FILES[$field] ?? [],$allowed ?: MediaLibrary::EXTENSIONS,$maxSize ?: 10485760);
    }

}

/** Sanity checks & warnings */
function check_environment() {
    $issues = [];
    if (!Env::has('pdo_mysql') && !Env::has('mysqli')) $issues[] = 'PDO MySQL or MySQLi required';
    if (!Env::has('json')) $issues[] = 'JSON extension required';
    if (!Env::has('mbstring') && !Env::has('iconv')) $issues[] = 'mbstring or iconv required';
    if (!is_writable(dirname(__DIR__) . '/cache')) $issues[] = 'cache/ directory not writable';
    if (!is_writable(dirname(__DIR__) . '/uploads')) $issues[] = 'uploads/ directory not writable';
    return $issues;
}
