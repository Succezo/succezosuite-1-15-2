<?php
/**
 * BookMe V1.3 API (admin only).
 * GET: fx-live&base=USD (live rates, public API; null on failure — the
 *   admin-supplied rate in the currency calculator remains the fallback),
 *   gateway-check (Razorpay live connectivity, masked — secret never returned),
 *   deliveries (verified webhook events awaiting explicit approval).
 * POST (CSRF): calendar-sync (Google/Microsoft API event, OAuth token),
 *   webhook-apply (explicit, amount-matched, idempotent — see BookMe13).
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/security_guard.php';
require_once __DIR__ . '/../includes/bookme-13.php';
require_once __DIR__ . '/../includes/oauth.php';

header('Content-Type: application/json; charset=utf-8');
$pdo = Database::getConnection();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? ($_POST['action'] ?? '');
$input = get_json_input(); if (!is_array($input)) $input = [];
foreach ($_POST as $k => $v) if (!isset($input[$k])) $input[$k] = $v;

try {
    if ($method === 'GET') {
        $user = require_auth();
        if ($action === 'fx-live') {
            $rates = BookMe13::fetchFxRates((string)($_GET['base'] ?? 'USD'));
            json_response($rates ?? ['error' => 'Live rates unavailable right now — use the admin-supplied rate instead']);
        }
        if ($action === 'gateway-check') {
            $settings = function_exists('get_admin_settings') ? get_admin_settings((string)$user['id']) : [];
            json_response(BookMe13::checkRazorpay((string)($settings['razorpay_key_id'] ?? ''), (string)($settings['razorpay_key_secret'] ?? '')));
        }
        if ($action === 'deliveries') {
            try { $s = $pdo->prepare("SELECT id, provider, event_type, status, created_at FROM bm6_deliveries WHERE admin_id=? AND status IN ('received_verified','applied') ORDER BY created_at DESC LIMIT 50"); $s->execute([$user['id']]); json_response(['deliveries' => $s->fetchAll()]); }
            catch (Throwable) { json_response(['deliveries' => []]); }
        }
        json_response(['error' => 'Unknown action'], 404);
    }
    if (in_array($method, ['POST'], true)) {
        $user = require_auth(); guard_api();
        if ($action === 'calendar-sync') {
            $provider = (string)($input['provider'] ?? '');
            $bookingId = (string)($input['booking_id'] ?? '');
            if (!in_array($provider, ['google', 'microsoft'], true) || $bookingId === '') json_response(['error' => 'provider (google|microsoft) and booking_id are required'], 400);
            $s = $pdo->prepare("SELECT * FROM bookings WHERE id=? AND admin_id=?"); $s->execute([$bookingId, $user['id']]); $booking = $s->fetch();
            if (!$booking) json_response(['error' => 'Booking not found'], 404);
            try {
                $token = (new OAuthConnections($pdo))->accessToken($provider, (string)$user['id']);
            } catch (Throwable $e) { json_response(['error' => $e->getMessage()], 400); }
            $result = BookMe13::createCalendarEvent($provider, $token, $booking);
            if (!empty($result['ok']) && $provider === 'google' && !empty($result['event_id'])) {
                try { $pdo->prepare("UPDATE bookings SET google_event_id=? WHERE id=? AND admin_id=?")->execute([$result['event_id'], $bookingId, $user['id']]); } catch (Throwable) {}
            }
            if (!empty($result['ok'])) { try { audit_log($user['id'], 'calendar_event_created', 'booking', $bookingId, ['provider' => $provider]); } catch (Throwable) {} }
            json_response($result, !empty($result['ok']) ? 200 : 400);
        }
        if ($action === 'sync-stock') {
            // V1.4: one-time repair for products whose two stock columns already diverged.
            // Conservative: both columns become the LOWER of the two, so stock is never
            // increased above what either system recorded. Manual adjustment after this is safe.
            $stmt = $pdo->prepare("UPDATE products SET stock_quantity=LEAST(stock, stock_quantity), stock=LEAST(stock, stock_quantity) WHERE admin_id=? AND stock<>stock_quantity");
            $stmt->execute([$user['id']]);
            try { audit_log($user['id'], 'stock_synced', 'product', null, ['products_fixed' => $stmt->rowCount()]); } catch (Throwable) {}
            json_response(['ok' => true, 'products_fixed' => $stmt->rowCount(), 'note' => 'Both stock columns set to the lower of the two. Check low-stock products and adjust manually if needed.']);
        }
        if ($action === 'webhook-apply') {
            $result = BookMe13::applyVerifiedPayment($pdo, (string)$user['id'], (string)($input['delivery_id'] ?? ''));
            json_response($result, !empty($result['ok']) ? 200 : 400);
        }
        json_response(['error' => 'Unknown action'], 404);
    }
    json_response(['error' => 'Method not allowed'], 405);
} catch (Throwable $e) {
    error_log('BookMe v13: ' . $e->getMessage());
    json_response(['error' => 'Request failed'], 500);
}
