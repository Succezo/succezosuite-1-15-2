<?php
/**
 * BookMe v6 API — additive only. It never writes to the legacy
 * `integrations` table, never mutates bookings/orders/payments, and
 * never returns a full secret (only masked values).
 *
 * Public (no auth, signature-verified only): POST ?action=webhook-receive&provider=razorpay|stripe
 *   — verifies the signature, logs the event to bm6_deliveries, returns 200/401.
 *   It deliberately does NOT change any order or payment status.
 * GET (admin): providers, integrations (masked), legacy, deliveries, calendar&booking_id=, readiness
 * POST (admin + CSRF): integration-save, integration-disable, integration-test,
 *   dispatch (explicit sync of one booking/order to enabled webhooks + Slack),
 *   slack-test (explicit test message only), sms-test (explicit, Twilio SMS)
 *   verification-check (Razorpay/Stripe signature check with a transient secret — not stored)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/security_guard.php';
require_once __DIR__ . '/../includes/bookme-v6.php';

$pdo = Database::getConnection();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? ($_POST['action'] ?? '');

// ---- Public webhook receiver (must run before the JSON/auth branch) ----
if ($action === 'webhook-receive' && $method === 'POST') {
    $provider = $_GET['provider'] ?? '';
    $body = file_get_contents('php://input') ?: '';
    $verified = false; $eventType = 'payment.webhook'; $owner = 'global';
    // Per-admin v6 secrets are tried first (a webhook has no session, so the
    // matching admin is the one whose secret verifies). Fail closed: no match = 401.
    try {
        BookMeV6::ensureTables($pdo);
        $s = $pdo->prepare("SELECT admin_id, config_json FROM bm6_integrations WHERE provider=? AND enabled=1");
        $s->execute([$provider]);
        foreach ($s->fetchAll() as $row) {
            $cfg = json_decode($row['config_json'] ?? '{}', true) ?: [];
            $secret = (string)($cfg['webhook_secret'] ?? '');
            if ($secret === '') continue;
            if ($provider === 'razorpay' && BookMeV6::verifyRazorpay($body, $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '', $secret)) { $verified = true; $owner = (string)$row['admin_id']; break; }
            if ($provider === 'stripe' && BookMeV6::verifyStripe($body, $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '', $secret)) { $verified = true; $owner = (string)$row['admin_id']; break; }
        }
    } catch (Throwable) {}
    if (!$verified && $provider === 'razorpay') {
        // Fallback: the global Razorpay webhook secret already in v2 Settings.
        $verified = BookMeV6::verifyRazorpay($body, $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '', (string)get_setting('razorpay_webhook_secret', ''));
        $eventType = 'payment.webhook.razorpay';
    } elseif ($provider === 'stripe') {
        $eventType = 'payment.webhook.stripe';
    }
    header('Content-Type: application/json; charset=utf-8');
    if (!$verified) { http_response_code(401); echo json_encode(['error' => 'Signature verification failed']); exit; }
    try {
        BookMeV6::ensureTables($pdo);
        $data = json_decode($body, true) ?: [];
        $pdo->prepare("INSERT INTO bm6_deliveries (id, admin_id, provider, event_type, payload_json, status, http_status) VALUES (?,?,?,?,?,?,?)")
            ->execute([BookMeV6::newId(), $owner, $provider, $eventType, $body, 'received_verified', 200]);
    } catch (Throwable) {}
    echo json_encode(['received' => true, 'verified' => true, 'note' => 'Logged only. No order or payment status was changed.']); exit;
}

header('Content-Type: application/json; charset=utf-8');
if (function_exists('cors')) cors();
if ($method === 'OPTIONS') { http_response_code(204); exit; }

$input = get_json_input();
if (!is_array($input)) $input = [];
foreach ($_POST as $k => $v) if (!isset($input[$k])) $input[$k] = $v;
$g = fn($k, $d = '') => $_GET[$k] ?? $input[$k] ?? $d;

try {
    if ($method === 'GET') {
        $user = require_auth();
        BookMeV6::ensureTables($pdo);
        switch ($action) {
            case 'providers': json_response(['providers' => BookMeV6::providers()]);
            case 'integrations': json_response(['integrations' => BookMeV6::listIntegrations($pdo, (string)$user['id'])]);
            case 'legacy': json_response(['legacy' => BookMeV6::legacyIntegrations($pdo, (string)$user['id'])]);
            case 'deliveries': {
                try { $s = $pdo->prepare("SELECT id, provider, event_type, status, http_status, created_at FROM bm6_deliveries WHERE admin_id=? ORDER BY created_at DESC LIMIT 100"); $s->execute([$user['id']]); json_response(['deliveries' => $s->fetchAll()]); } catch (Throwable) { json_response(['deliveries' => []]); }
            }
            case 'calendar': {
                $s = $pdo->prepare("SELECT b.*, s.name AS service_name, s.duration FROM bookings b LEFT JOIN services s ON s.id=b.service_id WHERE b.id=? AND b.admin_id=?");
                $s->execute([(string)$g('booking_id'), $user['id']]); $bk = $s->fetch();
                if (!$bk) json_response(['error' => 'Booking not found'], 404);
                $bk['time_slot'] = $bk['time_slot'] ?? $bk['time'] ?? '09:00';
                json_response(['google' => BookMeV6::googleCalendarUrl($bk), 'outlook' => BookMeV6::outlookCalendarUrl($bk)]);
            }
            case 'readiness': {
                $settings = function_exists('get_admin_settings') ? get_admin_settings((string)$user['id']) : [];
                json_response(BookMeV6::calendarReadiness($settings, BookMeV6::getIntegration($pdo, (string)$user['id'], 'google_calendar'), BookMeV6::getIntegration($pdo, (string)$user['id'], 'outlook_calendar')));
            }
            default: json_response(['error' => 'Unknown action'], 404);
        }
    }

    if (in_array($method, ['POST', 'PATCH'], true)) {
        $user = require_auth();
        guard_api();
        BookMeV6::ensureTables($pdo);
        switch ($action) {
            case 'integration-save': {
                $provider = (string)($input['provider'] ?? '');
                $config = is_array($input['config'] ?? null) ? $input['config'] : [];
                // Only known fields are stored; stray fields are dropped, not saved.
                $allowed = BookMeV6::providers()[$provider]['fields'] ?? null;
                if ($allowed === null) json_response(['error' => 'Unknown provider'], 400);
                $clean = [];
                foreach ($allowed as $f) if (isset($config[$f]) && is_string($config[$f])) $clean[$f] = trim($config[$f]);
                $id = BookMeV6::saveIntegration($pdo, (string)$user['id'], $provider, $clean, true);
                json_response(['id' => $id, 'provider' => $provider, 'status' => BookMeV6::statusFor($provider, $clean, null)]);
            }
            case 'integration-disable': {
                $pdo->prepare("UPDATE bm6_integrations SET enabled=0 WHERE admin_id=? AND provider=?")->execute([$user['id'], (string)($input['provider'] ?? '')]);
                json_response(['disabled' => true]);
            }
            case 'integration-test': {
                // Explicit test only. For a webhook: a signed test payload, HTTP result recorded.
                // For Slack: a test message is sent ONLY because the admin clicked Test.
                $provider = (string)($input['provider'] ?? '');
                $int = BookMeV6::getIntegration($pdo, (string)$user['id'], $provider);
                if (!$int) json_response(['error' => 'Integration not configured in v6'], 400);
                $cfg = $int['config'];
                if ($provider === 'slack') {
                    $res = BookMeV6::sendSlack($pdo, (string)$user['id'], 'test', ['customer_name' => 'BookMe test'], null);
                    $ok = ($res['status'] ?? '') === 'sent';
                    $pdo->prepare("UPDATE bm6_integrations SET last_test=?, last_test_at=NOW() WHERE id=?")->execute([$ok ? 'verified' : 'failed', $int['id']]);
                    json_response(['test' => $ok ? 'verified' : 'failed', 'detail' => $res]);
                }
                if (in_array($provider, ['webhook', 'crm_webhook'], true)) {
                    $results = BookMeV6::dispatchEvent($pdo, (string)$user['id'], 'test', ['customer_name' => 'BookMe test']);
                    $ok = !empty($results) && ($results[0]['status'] ?? '') === 'sent';
                    $pdo->prepare("UPDATE bm6_integrations SET last_test=?, last_test_at=NOW() WHERE id=?")->execute([$ok ? 'verified' : 'failed', $int['id']]);
                    json_response(['test' => $ok ? 'verified' : 'failed', 'detail' => $results]);
                }
                json_response(['test' => 'configured_unverified', 'note' => 'This provider has no safe automatic test in v6. See the Hub readiness check for what is still missing.']);
            }
            case 'dispatch': {
                // Explicit sync of ONE booking or order, chosen by the admin. Nothing is automatic.
                $kind = (string)($input['kind'] ?? 'booking');
                $id = (string)($input['id'] ?? '');
                $entity = null; $event = 'booking.created';
                if ($kind === 'booking') {
                    $s = $pdo->prepare("SELECT b.*, s.name AS service_name, s.duration FROM bookings b LEFT JOIN services s ON s.id=b.service_id WHERE b.id=? AND b.admin_id=?");
                    $s->execute([$id, $user['id']]); $entity = $s->fetch();
                    $event = 'booking.' . ($entity['status'] ?? 'created');
                } else {
                    $s = $pdo->prepare("SELECT * FROM orders WHERE id=? AND admin_id=?");
                    $s->execute([$id, $user['id']]); $entity = $s->fetch();
                    $event = 'order.' . ($entity['payment_status'] ?? 'created');
                }
                if (!$entity) json_response(['error' => 'Record not found'], 404);
                $entity['time_slot'] = $entity['time_slot'] ?? $entity['time'] ?? null;
                $webhooks = BookMeV6::dispatchEvent($pdo, (string)$user['id'], $kind, $entity);
                $slack = BookMeV6::sendSlack($pdo, (string)$user['id'], $event, $entity);
                json_response(['webhooks' => $webhooks, 'slack' => $slack]);
            }
            case 'slack-test': {
                $res = BookMeV6::sendSlack($pdo, (string)$user['id'], 'test', ['customer_name' => 'BookMe test']);
                json_response($res);
            }
            case 'sms-test': {
                $int = BookMeV6::getIntegration($pdo, (string)$user['id'], 'twilio_sms');
                if (!$int) json_response(['error' => 'Twilio SMS not configured in v6'], 400);
                json_response(BookMeV6::sendTwilioSms($int['config'], (string)($input['to'] ?? ''), 'BookMe test message.'));
            }
            case 'verification-check': {
                // Transient check only: the secret is used for this one HMAC and never stored.
                $provider = (string)($input['provider'] ?? '');
                $body = (string)($input['payload'] ?? '');
                $sig = (string)($input['signature'] ?? '');
                $secret = (string)($input['secret'] ?? '');
                if ($provider === 'razorpay') json_response(['verified' => BookMeV6::verifyRazorpay($body, $sig, $secret)]);
                if ($provider === 'stripe') json_response(['verified' => BookMeV6::verifyStripe($body, $sig, $secret)]);
                json_response(['error' => 'Unknown provider'], 400);
            }
            case 'tracking-link': {
                json_response(['url' => BookMeV6::trackingUrl((string)($input['courier'] ?? ''), (string)($input['tracking_id'] ?? ''))]);
            }
            case 'analytics-snippet': {
                json_response(['snippet' => BookMeV6::analyticsSnippet((string)($input['kind'] ?? ''), (string)($input['id'] ?? ''))]);
            }
            default: json_response(['error' => 'Unknown action'], 404);
        }
    }
    json_response(['error' => 'Method not allowed'], 405);
} catch (InvalidArgumentException $e) {
    json_response(['error' => $e->getMessage()], 400);
} catch (Throwable $e) {
    error_log('BookMe v6: ' . $e->getMessage());
    json_response(['error' => 'Request failed'], 500);
}
