<?php
declare(strict_types=1);

// Process environment wins over .env, then the legacy installer configuration.
$legacy = is_file(__DIR__ . '/env.php') ? require __DIR__ . '/env.php' : [];
$dotenv = [];
$path = dirname(__DIR__) . '/.env';
if (is_file($path)) {
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $value = trim($value);
        if (strlen($value) >= 2 && in_array($value[0], ['"', "'"], true) && $value[0] === substr($value, -1)) {
            $value = substr($value, 1, -1);
        } else {
            $value = preg_replace('/\s+#.*$/', '', $value);
        }
        $dotenv[trim($key)] = $value;
    }
}
$defaults = [
    'APP_NAME' => 'SuccezoSuite', 'APP_ENV' => 'production', 'APP_DEBUG' => false, 'APP_URL' => '',
    'APP_TIMEZONE' => 'UTC', 'DB_HOST' => 'localhost', 'DB_PORT' => 3306,
    'DB_NAME' => 'bookme', 'DB_USER' => 'bookme', 'DB_PASS' => '',
    'BCRYPT_COST' => 12, 'SESSION_LIFETIME' => 28800, 'SESSION_SAVE_PATH' => '', 'RATE_LIMIT_DIR' => '',
    'MEDIA_STORAGE_PATH' => '',
    'FORCE_HTTPS' => false, 'TRUSTED_PROXIES' => '', 'CRON_SECRET' => '',
    'SEARCH_CONSOLE_VERIFICATION' => '', 'BING_SITE_VERIFICATION' => '', 'GA_MEASUREMENT_ID' => '', 'RUM_ENABLED' => false,
];
foreach (array_unique(array_merge(array_keys($defaults), array_keys($legacy), array_keys($dotenv))) as $key) {
    if (defined($key)) continue;
    $value = getenv($key);
    if ($value === false) $value = $dotenv[$key] ?? $legacy[$key] ?? $defaults[$key] ?? '';
    if (in_array($key, ['APP_DEBUG', 'FORCE_HTTPS', 'RUM_ENABLED'], true)) $value = filter_var($value, FILTER_VALIDATE_BOOLEAN);
    if (in_array($key, ['DB_PORT', 'BCRYPT_COST', 'SESSION_LIFETIME'], true)) $value = (int)$value;
    define($key, $value);
}
