<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/functions.php';
header('Content-Type: application/json');
if (!RUM_ENABLED || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(404); exit; }
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 2048) { http_response_code(413); exit; }
$data = json_decode(file_get_contents('php://input', false, null, 0, 2049), true);
if (!is_array($data) || !hash_equals($_SESSION['csrf'] ?? '', (string)($data['csrf_token'] ?? '')) || empty($_SESSION['csrf'])) { http_response_code(403); exit; }
if (!in_array($data['name'] ?? '', ['LCP','CLS','INP','JS_ERROR'], true) || !is_numeric($data['value'] ?? null) || $data['value'] < 0 || $data['value'] > 600000) { http_response_code(400); exit; }
$path = (string)($data['path'] ?? '');
if (!preg_match('#^/(?:p/[a-z0-9_-]+|page/[a-z0-9_-]+|shop(?:/(?:product|category)/[a-z0-9_-]+)?)?$#D', $path)) { http_response_code(400); exit; }
$window = (int)floor(time() / 60);
if (($_SESSION['rum_window'] ?? null) !== $window) { $_SESSION['rum_window'] = $window; $_SESSION['rum_count'] = 0; }
if (++$_SESSION['rum_count'] > 20) { http_response_code(429); exit; }
$file = AppConfig::ROOT_PATH . '/logs/vitals-' . gmdate('Y-m-d') . '.jsonl';
if (!is_dir(dirname($file))) mkdir(dirname($file), 0750, true);
if (!is_file($file) || filesize($file) < 5 * 1024 * 1024) file_put_contents($file, json_encode(['time'=>gmdate(DATE_ATOM),'path'=>$path,'metric'=>$data['name'],'value'=>(float)$data['value']]) . "\n", FILE_APPEND | LOCK_EX);
http_response_code(204);
