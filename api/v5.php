<?php
/**
 * BookMe v5 API (additive; v2, v3 and v4 APIs untouched).
 *
 * GET (public, pure calculations): tax, currency-convert, gst-split
 * GET (admin only): health, wa-queue, variants, export?kind=bookings|customers|orders (CSV download),
 *   customer-export&email= (JSON, GDPR-style personal data export)
 * POST (admin only, CSRF): preset-apply, variant-winner, wa-process
 *   (wa-process runs the queue worker for this admin; without a WhatsApp
 *   provider configured it reports not_configured and sends nothing)
 *
 * Exports are capped at 5000 rows and are admin-only. They are a portable
 * export, not a full database backup — mysqldump remains the backup tool.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/security_guard.php';
require_once __DIR__ . '/../includes/bookme-v5.php';

if (($_GET['action'] ?? '') === 'export') {
    // CSV branch must run before the JSON header below.
    require_once __DIR__ . '/../includes/bookme-v4.php';
    $user = require_auth();
    $kind = in_array($_GET['kind'] ?? 'bookings', ['bookings', 'customers', 'orders'], true) ? $_GET['kind'] : 'bookings';
    $map = [
        'bookings' => ["SELECT id, date, time_slot AS time, COALESCE(NULLIF(visitor_name,''), customer_name) AS customer, service_name AS service, status FROM bookings WHERE admin_id=? ORDER BY date DESC LIMIT 5000", ['id', 'date', 'time', 'customer', 'service', 'status']],
        'customers' => ["SELECT id, name, email, phone FROM customers WHERE admin_id=? ORDER BY created_at DESC LIMIT 5000", ['id', 'name', 'email', 'phone']],
        'orders' => ["SELECT id, order_number, customer_name AS customer, total, status, payment_status FROM orders WHERE admin_id=? ORDER BY created_at DESC LIMIT 5000", ['id', 'order_number', 'customer', 'total', 'status', 'payment_status']],
    ];
    try {
        $s = $pdo = Database::getConnection();
        $stmt = $pdo->prepare($map[$kind][0]); $stmt->execute([$user['id']]); $rows = $stmt->fetchAll();
        $lines = [implode(',', $map[$kind][1])];
        foreach ($rows as $r) { $cells = []; foreach ($map[$kind][1] as $h) $cells[] = $r[$h] ?? ''; $lines[] = BookMeV4::csvRow($cells); }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="bookme-' . $kind . '-' . date('Y-m-d') . '.csv"');
        echo implode("\n", $lines) . "\n"; exit;
    } catch (Throwable $e) {
        error_log('BookMe v5 export: ' . $e->getMessage());
        http_response_code(500); echo "Export failed.\n"; exit;
    }
}

header('Content-Type: application/json; charset=utf-8');
if (function_exists('cors')) cors();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') { http_response_code(204); exit; }

$pdo = Database::getConnection();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? ($_POST['action'] ?? '');
$input = get_json_input();
if (!is_array($input)) $input = [];
foreach ($_POST as $k => $v) if (!isset($input[$k])) $input[$k] = $v;
$g = fn($k, $d = '') => $_GET[$k] ?? $input[$k] ?? $d;

try {
    if ($method === 'GET') {
        switch ($action) {
            case 'tax': {
                $mode = (string)$g('mode', 'exclusive');
                json_response($mode === 'inclusive' ? BookMeV5::taxInclusive((float)$g('amount', 0), (float)$g('rate', 18)) : BookMeV5::taxExclusive((float)$g('amount', 0), (float)$g('rate', 18)));
            }
            case 'currency-convert': json_response(['converted' => BookMeV5::convertCurrency((float)$g('amount', 0), (float)$g('rate', 1)), 'symbol' => BookMeV5::currencySymbol((string)$g('to', 'INR'))]);
            case 'gst-split': json_response(BookMeV5::gstSplit((float)$g('tax', 0), (bool)$g('intra_state', true)));
        }
        $user = require_auth();
        if ($action === 'health') {
            $settings = function_exists('get_admin_settings') ? get_admin_settings((string)$user['id']) : [];
            $stats = ['services' => 0, 'staff' => 0, 'pending_bookings' => 0, 'low_stock' => 0, 'overdue_invoices' => 0, 'waitlist' => 0];
            $queries = [
                'services' => "SELECT COUNT(*) FROM services WHERE admin_id=? AND is_active=1",
                'staff' => "SELECT COUNT(*) FROM staff WHERE admin_id=? AND is_active=1",
                'pending_bookings' => "SELECT COUNT(*) FROM bookings WHERE admin_id=? AND status='pending'",
                'low_stock' => "SELECT COUNT(*) FROM products WHERE admin_id=? AND stock_quantity <= reorder_level",
                'overdue_invoices' => "SELECT COUNT(*) FROM invoices WHERE admin_id=? AND payment_status IN ('pending','overdue') AND due_date < CURDATE()",
                'waitlist' => "SELECT COUNT(*) FROM bm3d_waitlist WHERE admin_id=? AND status='waiting'",
            ];
            foreach ($queries as $k => $sql) { try { $s = $pdo->prepare($sql); $s->execute([$user['id']]); $stats[$k] = (int)$s->fetchColumn(); } catch (Throwable) {} }
            json_response(BookMeV5::businessHealth($stats, $settings));
        }
        if ($action === 'wa-queue') {
            try {
                $s = $pdo->prepare("SELECT id, phone, template_name, body, status, attempts, created_at FROM bm4_wa_queue WHERE admin_id=? ORDER BY created_at DESC LIMIT 100");
                $s->execute([$user['id']]); json_response(['queue' => $s->fetchAll()]);
            } catch (Throwable) { json_response(['queue' => []]); }
        }
        if ($action === 'variants') {
            $s = $pdo->prepare("SELECT id, name, weight, views, conversions, is_active FROM bm4_page_variants WHERE page_id=? AND admin_id=? ORDER BY created_at");
            $s->execute([(string)$g('page_id'), $user['id']]);
            $variants = $s->fetchAll();
            foreach ($variants as &$v) $v['conversion_rate'] = BookMeV5::variantConversionRate($v);
            json_response(['variants' => $variants]);
        }
        if ($action === 'customer-export') {
            $email = (string)$g('email');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_response(['error' => 'A valid email is required'], 400);
            // V1.2: service reviews (v3) are keyed by customer_name, not email.
            // They are now included ONLY when the email first resolves to a customer
            // record, and the reviews are then matched by that customer's name —
            // labelled as a name match, never presented as an email match.
            $data = ['email' => $email, 'bookings' => [], 'orders' => [], 'waitlist' => [], 'reviews_by_name_match' => []];
            foreach (['bookings' => "SELECT id, date, time_slot, service_name, status FROM bookings WHERE admin_id=? AND (visitor_email=? OR customer_email=?) ORDER BY date DESC LIMIT 500",
                      'orders' => "SELECT id, order_number, total, status, payment_status FROM orders WHERE admin_id=? AND customer_email=? ORDER BY created_at DESC LIMIT 500",
                      'waitlist' => "SELECT id, service_id, preferred_date, status FROM bm3d_waitlist WHERE admin_id=? AND customer_email=? ORDER BY created_at DESC LIMIT 100"] as $key => $sql) {
                try { $s = $pdo->prepare($sql); $s->execute($key === 'bookings' ? [$user['id'], $email, $email] : [$user['id'], $email]); $data[$key] = $s->fetchAll(); } catch (Throwable) {}
            }
            try {
                $s = $pdo->prepare("SELECT name FROM customers WHERE admin_id=? AND email=? LIMIT 1"); $s->execute([$user['id'], $email]);
                $custName = $s->fetchColumn();
                if ($custName) {
                    $s = $pdo->prepare("SELECT id, service_id, rating, comment, status FROM bm3d_reviews WHERE admin_id=? AND customer_name=? ORDER BY created_at DESC LIMIT 500");
                    $s->execute([$user['id'], $custName]); $data['reviews_by_name_match'] = $s->fetchAll();
                }
            } catch (Throwable) {}
            json_response($data);
        }
        json_response(['error' => 'Unknown action'], 404);
    }

    if (in_array($method, ['POST', 'PATCH'], true)) {
        $user = require_auth();
        guard_api();
        switch ($action) {
            case 'preset-apply': {
                $result = BookMeV5::applyBusinessPreset($pdo, (string)$user['id'], (string)($input['preset'] ?? ''));
                try { if (function_exists('set_setting')) set_setting($pdo, 'industry', $result['preset'], (string)$user['id']); } catch (Throwable) {}
                try { if (function_exists('set_setting') && !empty($result['business_hours'])) set_setting($pdo, 'business_hours', $result['business_hours'], (string)$user['id']); } catch (Throwable) {}
                json_response($result);
            }
            case 'variant-winner': json_response(BookMeV5::applyAbWinner($pdo, (string)$user['id'], (string)($input['page_id'] ?? ''), (int)($input['min_views'] ?? 30)));
            case 'wa-process': {
                $settings = function_exists('get_admin_settings') ? get_admin_settings((string)$user['id']) : [];
                json_response(BookMeV5::processWaQueue($pdo, (string)$user['id'], $settings));
            }
            default: json_response(['error' => 'Unknown action'], 404);
        }
    }
    json_response(['error' => 'Method not allowed'], 405);
} catch (InvalidArgumentException $e) {
    json_response(['error' => $e->getMessage()], 400);
} catch (DomainException $e) {
    json_response(['error' => $e->getMessage()], 409);
} catch (Throwable $e) {
    error_log('BookMe v5: ' . $e->getMessage());
    json_response(['error' => 'Request failed'], 500);
}
