<?php
// Router for Apache rewrites and PHP's development server.
$root = __DIR__;
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
if (str_contains($path, '..') || str_contains($path, "\0") || str_contains($path, '\\') ||
    preg_match('#^/(?:\.|config(?:/|$)|data(?:/|$)|database(?:/|$)|includes(?:/|$)|views(?:/|$)|templates(?:/|$)|backups(?:/|$)|cache(?:/|$)|logs(?:/|$)|sessions(?:/|$)|scripts(?:/|$)|tests(?:/|$)|docker(?:/|$)|node_modules(?:/|$)|vendor(?:/|$))#i', $path)) {
    http_response_code(404); exit('Not found');
}
if (preg_match('#^/uploads/.*\.(?:php[0-9]*|phtml|phar)$#i', $path)) { http_response_code(404); exit; }
if (in_array($path, ['/robots.txt', '/sitemap.xml'], true)) { require $root . '/scripts/seo-endpoints.php'; return; }
if ($path === '/index.php') { require_once $root . '/config/config.php'; Seo::redirect('/'); }
if (preg_match('#^/page/([a-z0-9_-]+)/?$#i', $path, $match)) { $_GET['slug'] = strtolower($match[1]); require $root . '/public/page.php'; return; }
if (preg_match('#^/shop(?:/(product|category)/([a-z0-9_-]+))?/?$#i', $path, $match)) {
    if (strtolower($match[1] ?? '') === 'product') { $_GET['slug'] = strtolower($match[2]); $_GET['view'] = 'product'; }
    if (strtolower($match[1] ?? '') === 'category') $_GET['category'] = strtolower($match[2]);
    require $root . '/shop.php'; return;
}
if ($path === '/') { require $root . '/index.php'; return; }
if (in_array($path, ['/billing/view', '/billing/view.php'], true)) { require $root . '/public/billing/view.php'; return; }
if (preg_match('#^/p/([a-z0-9_-]+)/?$#i', $path, $match)) {
    $_GET['slug'] = strtolower($match[1]); require $root . '/public/p/index.php'; return;
}
if (preg_match('#^/manage/([a-f0-9]+)/?$#i', $path, $match)) {
    $_GET['t'] = $match[1]; require $root . '/manage.php'; return;
}
$target = $root . $path;
if (is_dir($target) && is_file($target . '/index.php')) { require $target . '/index.php'; return; }
if (is_file($target)) {
    if (strtolower(pathinfo($target, PATHINFO_EXTENSION)) === 'php') { require $target; return; }
    if (PHP_SAPI === 'cli-server') return false;
    http_response_code(404); exit;
}
if (is_file($target . '.php')) { require $target . '.php'; return; }
if (preg_match('#^/api/([a-z-]+)(?:/.*)?$#', $path, $match)) {
    if (is_file($root . '/api/' . $match[1] . '/index.php')) { require $root . '/api/' . $match[1] . '/index.php'; return; }
    if (is_file($root . '/api/' . $match[1] . '.php')) { require $root . '/api/' . $match[1] . '.php'; return; }
    $parts = explode('/', trim($path, '/'));
    $resource = $parts[1]; $id = $parts[2] ?? null; $sub = $parts[3] ?? null;
    $method = $_SERVER['REQUEST_METHOD'];
    require $root . '/api/all-api.php'; return;
}
require_once $root . '/config/config.php';
Seo::notFound('The requested page does not exist.');
