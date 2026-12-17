<?php
declare(strict_types=1);

// Status and route class only: never log query strings, tokens, form data or exception traces here.
register_shutdown_function(static function (): void {
    $error = error_get_last();
    $fatal = $error && in_array($error['type'], [E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR], true);
    $status = $fatal ? 500 : http_response_code();
    if ($fatal && !headers_sent()) {
        http_response_code(500); header('X-Robots-Tag: noindex');
        if (!APP_DEBUG) {
            while (ob_get_level() > 0) ob_end_clean();
            header('Content-Type: text/html; charset=UTF-8');
            echo '<!DOCTYPE html><html lang="en"><head><title>Unable to complete request</title><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><main><h1>Unable to complete request</h1><p>Please try again later.</p><a href="/">Home</a></main></body></html>';
        }
    }
    if ($status < 400) return;
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $route = preg_match('#^/(?:p/|page/|shop(?:/|$)|robots\.txt$|sitemap\.xml$)#', $path) ? $path : '/' . (explode('/', trim($path, '/'))[0] ?? '');
    if (strlen($route) > 200) $route = substr($route, 0, 200);
    $file = AppConfig::CACHE_PATH . '/http-errors-' . gmdate('Y-m-d') . '.jsonl';
    if (!is_file($file) || filesize($file) < 5 * 1024 * 1024) error_log(json_encode(['time'=>gmdate(DATE_ATOM),'status'=>$status,'route'=>$route]) . "\n", 3, $file);
});
