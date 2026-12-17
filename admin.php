<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/.admin-headers.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/landing.php';

$pdo = Database::getConnection();
$user = current_user();
if (!$user) { header('Location: /login.php'); exit; }

$view = $_GET['view'] ?? 'dashboard';
$allowedViews = ['dashboard','bookings','pos','inventory','customers','billing','labels','reports','industry_templates','landing_builder','form_builder','chat_wizard','whatsapp','meetings','payments','shipments','google','microsoft','roles','settings','team','finance','marketing','integrations','resources','tools','shop','media','experience','growth','integrations_plus','business360','notifications','security','audit','backup','themes','branches','accounting','payroll','pipeline','subscriptions','booking_fields'];
if (!in_array($view, $allowedViews, true)) { http_response_code(404); exit('View not found'); }
require_once __DIR__ . '/includes/authorization.php';
require_account_access($view, ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET');

// Check for subdirectory views (e.g. views/google/index.php) first, then flat files
$viewFile = __DIR__ . '/views/' . $view . '/index.php';
if (!file_exists($viewFile)) {
    $viewFile = __DIR__ . '/views/' . $view . '.php';
}
if (!file_exists($viewFile)) { http_response_code(404); echo "View not found"; exit; }

$siteName = get_setting('site_name', 'SuccezoSuite');
$themeColor = get_setting('theme_color', '#3b82f6');
$csrfToken = csrfToken();
$currentView = $view;
$pageTitle = ucfirst(str_replace('_', ' ', $view));

include $viewFile;

if (!empty($GLOBALS['bookme_layout_open'])) require __DIR__ . '/templates/layout_end.php';
