<?php
/**
 * BookMe v4 API (additive; v2 and v3 APIs untouched).
 *
 * GET (public, pure calculations — no data written, no auth needed):
 *   recurring-dates, cancellation-fee, seo-score, chat-route, wa-validate,
 *   join-window, convert-time, rfm, lead-score, instalments, aging,
 *   funnel, field-visible, spam-score, stock-days, bundle-price,
 *   variant-price, loyalty-value, utm, moving-average, growth
 * GET (admin only):
 *   next-actions, notifications, gift-card?code=
 * POST (admin only, CSRF via guard_api):
 *   series, checkin, page-version, wa-queue, gift-card, gift-redeem, webhook-sign,
 *   held-cart, referral, notify, leave, stock-batch, installment-plan
 * POST (public, CSRF + rate limit): chat-rating
 * GET (admin only, download): ics&booking_id=  — returns a .ics file
 *
 * webhook-sign is a tool, not a stored secret: the caller supplies the
 * secret and payload, the API returns the HMAC so it can be verified
 * against a receiver. Nothing is stored.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/security_guard.php';
require_once __DIR__ . '/../includes/bookme-v4.php';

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
            case 'recurring-dates': json_response(['dates' => BookMeV4::recurringDates((string)$g('start'), (string)$g('frequency', 'weekly'), (int)$g('count', 4))]);
            case 'cancellation-fee': json_response(BookMeV4::cancellationFee((float)$g('price', 0), (string)$g('date'), (string)$g('time', '09:00'), (int)$g('free_hours', 24), (float)$g('fee_percent', 50)));
            case 'seo-score': json_response(BookMeV4::seoScore((string)$g('title'), (string)$g('description'), json_decode((string)$g('blocks', '[]'), true) ?: []));
            case 'chat-route': json_response(['route' => BookMeV4::routeChat((string)$g('message'))]);
            case 'wa-validate': json_response(BookMeV4::validateWaTemplate((string)$g('body')));
            case 'join-window': json_response(['can_join' => BookMeV4::canJoinMeeting((string)$g('date'), (string)$g('time', '09:00'), (int)$g('duration', 60))]);
            case 'convert-time': json_response(['converted' => BookMeV4::convertTime((string)$g('datetime'), (string)$g('from', 'UTC'), (string)$g('to', 'Asia/Kolkata'))]);
            case 'rfm': json_response(['segment' => BookMeV4::rfmSegment((int)$g('recency', 999), (int)$g('frequency', 0), (float)$g('monetary', 0))]);
            case 'lead-score': json_response(['score' => BookMeV4::leadScore((string)$g('source', 'website'), (int)$g('interactions', 0), (float)$g('budget', 0))]);
            case 'instalments': json_response(['instalments' => BookMeV4::instalments((float)$g('total', 0), (int)$g('count', 3), (string)$g('first_due', date('Y-m-d')))]);
            case 'aging': json_response(['bucket' => BookMeV4::agingBucket((string)$g('due_date')), 'dunning_stage' => BookMeV4::dunningStage((string)$g('due_date'))]);
            case 'funnel': json_response(BookMeV4::funnelRates((int)$g('visits', 0), (int)$g('leads', 0), (int)$g('bookings', 0), (int)$g('completed', 0)));
            case 'field-visible': json_response(['visible' => BookMeV4::fieldVisible(json_decode((string)$g('conditions', '[]'), true) ?: [], json_decode((string)$g('answers', '{}'), true) ?: [])]);
            case 'spam-score': json_response(['score' => BookMeV4::spamScore((bool)$g('honeypot', false), (int)$g('seconds', 30), (string)$g('message'))]);
            case 'stock-days': json_response(['days_left' => BookMeV4::stockDaysLeft((int)$g('stock', 0), (float)$g('daily_usage', 0))]);
            case 'bundle-price': json_response(['price' => BookMeV4::bundlePrice(array_map('floatval', explode(',', (string)$g('prices', ''))), (float)$g('discount', 10))]);
            case 'variant-price': json_response(['price' => BookMeV4::variantPrice((float)$g('base', 0), array_map('floatval', explode(',', (string)$g('deltas', ''))))]);
            case 'loyalty-value': json_response(['value' => BookMeV4::loyaltyValue((int)$g('points', 0))]);
            case 'utm': json_response(['url' => BookMeV4::utmUrl((string)$g('base'), (string)$g('source'), (string)$g('medium'), (string)$g('campaign'))]);
            case 'moving-average': json_response(['average' => BookMeV4::movingAverage(array_map('floatval', explode(',', (string)$g('values', ''))))]);
            case 'growth': json_response(['growth_percent' => BookMeV4::growthPercent((float)$g('current', 0), (float)$g('previous', 0))]);
        }
        // Admin-only reads below.
        $user = require_auth();
        if ($action === 'next-actions') {
            $stats = ['pending_bookings' => 0, 'waitlist' => 0, 'low_stock' => 0, 'pending_reviews' => 0, 'overdue_invoices' => 0];
            try { $s = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE admin_id=? AND status='pending'"); $s->execute([$user['id']]); $stats['pending_bookings'] = (int)$s->fetchColumn(); } catch (Throwable) {}
            try { $s = $pdo->prepare("SELECT COUNT(*) FROM bm3d_waitlist WHERE admin_id=? AND status='waiting'"); $s->execute([$user['id']]); $stats['waitlist'] = (int)$s->fetchColumn(); } catch (Throwable) {}
            try { $s = $pdo->prepare("SELECT COUNT(*) FROM bm3d_reviews WHERE admin_id=? AND status='pending'"); $s->execute([$user['id']]); $stats['pending_reviews'] = (int)$s->fetchColumn(); } catch (Throwable) {}
            try { $s = $pdo->prepare("SELECT COUNT(*) FROM products WHERE admin_id=? AND stock_quantity <= reorder_level"); $s->execute([$user['id']]); $stats['low_stock'] = (int)$s->fetchColumn(); } catch (Throwable) {}
            try { $s = $pdo->prepare("SELECT COUNT(*) FROM invoices WHERE admin_id=? AND payment_status IN ('pending','partial','overdue') AND due_date < CURDATE()"); $s->execute([$user['id']]); $stats['overdue_invoices'] = (int)$s->fetchColumn(); } catch (Throwable) {}
            json_response(['actions' => BookMeV4::nextBestActions($stats), 'stats' => $stats]);
        }
        if ($action === 'notifications') {
            BookMeV4::ensureTables($pdo);
            $s = $pdo->prepare("SELECT * FROM bm4_notifications WHERE admin_id=? ORDER BY created_at DESC LIMIT 50"); $s->execute([$user['id']]); json_response(['notifications' => $s->fetchAll()]);
        }
        if ($action === 'gift-card') {
            BookMeV4::ensureTables($pdo);
            $s = $pdo->prepare("SELECT code, balance, status, expires_at FROM bm4_gift_cards WHERE admin_id=? AND code=?"); $s->execute([$user['id'], (string)$g('code')]);
            $card = $s->fetch(); if (!$card) json_response(['error' => 'Gift card not found'], 404);
            json_response(['card' => $card]);
        }
        if ($action === 'ics') {
            $bid = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$g('booking_id'));
            $s = $pdo->prepare("SELECT b.*, s.name AS service_name FROM bookings b LEFT JOIN services s ON s.id=b.service_id WHERE b.id=? AND b.admin_id=?");
            $s->execute([$bid, $user['id']]); $booking = $s->fetch();
            if (!$booking) json_response(['error' => 'Booking not found'], 404);
            header('Content-Type: text/calendar; charset=utf-8');
            header('Content-Disposition: attachment; filename="booking-' . $bid . '.ics"');
            echo BookMeV4::icsForBooking($booking); exit;
        }
        json_response(['error' => 'Unknown action'], 404);
    }

    if ($method === 'POST' && $action === 'chat-rating') {
        guard_public_booking();
        BookMeV4::ensureTables($pdo);
        $rating = (int)($input['rating'] ?? 0);
        if ($rating < 1 || $rating > 5) json_response(['error' => 'Rating must be 1–5'], 400);
        // Admin for a public chat rating comes from the page owner if supplied; otherwise it is stored under 'global' and filtered per admin in the hub.
        $pdo->prepare("INSERT INTO bm4_chat_ratings (id, admin_id, visitor_id, rating, comment) VALUES (?,?,?,?,?)")->execute([BookMeV4::newId(), (string)($input['admin_id'] ?? 'global'), $input['visitor_id'] ?? null, $rating, $input['comment'] ?? null]);
        json_response(['success' => true], 201);
    }

    if (in_array($method, ['POST', 'PATCH'], true)) {
        $user = require_auth();
        guard_api();
        switch ($action) {
            case 'series': {
                $dates = BookMeV4::recurringDates((string)($input['start_date'] ?? ''), (string)($input['frequency'] ?? 'weekly'), (int)($input['occurrences'] ?? 4));
                BookMeV4::ensureTables($pdo);
                $id = BookMeV4::newId();
                $pdo->prepare("INSERT INTO bm4_series (id, admin_id, service_id, staff_id, customer_name, customer_email, frequency, start_date, time_slot, occurrences) VALUES (?,?,?,?,?,?,?,?,?,?)")
                    ->execute([$id, $user['id'], $input['service_id'] ?? '', $input['staff_id'] ?? null, $input['customer_name'] ?? '', $input['customer_email'] ?? '', $input['frequency'] ?? 'weekly', $input['start_date'] ?? '', $input['time_slot'] ?? '', count($dates)]);
                BookMeV4::audit($pdo, (string)$user['id'], (string)$user['id'], 'series_created', 'series', $id, null, ['dates' => $dates]);
                json_response(['id' => $id, 'dates' => $dates], 201);
            }
            case 'checkin': {
                $bid = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($input['booking_id'] ?? ''));
                $own = $pdo->prepare("SELECT id FROM bookings WHERE id=? AND admin_id=?"); $own->execute([$bid, $user['id']]);
                if (!$own->fetch()) json_response(['error' => 'Booking not found'], 404);
                json_response(BookMeV4::checkIn($pdo, (string)$user['id'], $bid));
            }
            case 'page-version': json_response(['id' => BookMeV4::snapshotPageVersion($pdo, (string)$user['id'], (string)($input['page_id'] ?? ''), $input['blocks'] ?? [], $input['note'] ?? null)], 201);
            case 'wa-queue': {
                $check = BookMeV4::validateWaTemplate((string)($input['body'] ?? ''));
                if (!$check['valid']) json_response(['error' => implode(' ', $check['issues'])], 400);
                json_response(['id' => BookMeV4::queueWa($pdo, (string)$user['id'], (string)($input['phone'] ?? ''), (string)($input['template_name'] ?? 'booking_confirmation'), (string)($input['body'] ?? ''))], 201);
            }
            case 'gift-card': json_response(BookMeV4::createGiftCard($pdo, (string)$user['id'], (float)($input['amount'] ?? 0), $input['expires_at'] ?? null), 201);
            case 'gift-redeem': json_response(BookMeV4::redeemGiftCard($pdo, (string)$user['id'], (string)($input['code'] ?? ''), (float)($input['amount'] ?? 0)));
            case 'held-cart': json_response(['id' => BookMeV4::holdCart($pdo, (string)$user['id'], $input['items'] ?? [], (float)($input['total'] ?? 0), $input['note'] ?? null)], 201);
            case 'referral': {
                BookMeV4::ensureTables($pdo);
                $code = BookMeV4::referralCode((string)($input['referrer_email'] ?? ''));
                $pdo->prepare("INSERT INTO bm4_referrals (id, admin_id, referrer_email, code) VALUES (?,?,?,?)")->execute([BookMeV4::newId(), $user['id'], $input['referrer_email'] ?? '', $code]);
                json_response(['code' => $code], 201);
            }
            case 'notify': json_response(['id' => BookMeV4::notify($pdo, (string)$user['id'], (string)($input['kind'] ?? 'info'), (string)($input['title'] ?? ''), $input['body'] ?? null, $input['link'] ?? null)], 201);
            case 'leave': {
                $days = BookMeV4::leaveDays((string)($input['start_date'] ?? ''), (string)($input['end_date'] ?? ''));
                BookMeV4::ensureTables($pdo);
                $id = BookMeV4::newId();
                $pdo->prepare("INSERT INTO bm4_leave_requests (id, admin_id, staff_id, kind, start_date, end_date, reason) VALUES (?,?,?,?,?,?,?)")
                    ->execute([$id, $user['id'], $input['staff_id'] ?? '', $input['kind'] ?? 'annual', $input['start_date'] ?? '', $input['end_date'] ?? '', $input['reason'] ?? null]);
                json_response(['id' => $id, 'days' => $days], 201);
            }
            case 'stock-batch': {
                BookMeV4::ensureTables($pdo);
                $id = BookMeV4::newId();
                $pdo->prepare("INSERT INTO bm4_stock_batches (id, admin_id, product_id, batch_code, quantity, expires_at) VALUES (?,?,?,?,?,?)")
                    ->execute([$id, $user['id'], $input['product_id'] ?? '', $input['batch_code'] ?? null, (int)($input['quantity'] ?? 0), $input['expires_at'] ?? null]);
                json_response(['id' => $id], 201);
            }
            case 'installment-plan': {
                $plan = BookMeV4::instalments((float)($input['total'] ?? 0), (int)($input['count'] ?? 3), (string)($input['first_due'] ?? date('Y-m-d')));
                BookMeV4::ensureTables($pdo);
                foreach ($plan as $p) {
                    $pdo->prepare("INSERT INTO bm4_installments (id, invoice_id, admin_id, number, amount, due_date) VALUES (?,?,?,?,?,?)")
                        ->execute([BookMeV4::newId(), $input['invoice_id'] ?? '', $user['id'], $p['number'], $p['amount'], $p['due_date']]);
                }
                json_response(['instalments' => $plan], 201);
            }
            case 'webhook-sign': json_response(['signature' => BookMeV4::webhookSignature((string)($input['secret'] ?? ''), (string)($input['payload'] ?? '{}')), 'next_retry_seconds' => BookMeV4::webhookNextRetry((int)($input['attempts'] ?? 0))]);
            default: json_response(['error' => 'Unknown action'], 404);
        }
    }
    json_response(['error' => 'Method not allowed'], 405);
} catch (InvalidArgumentException $e) {
    json_response(['error' => $e->getMessage()], 400);
} catch (DomainException $e) {
    json_response(['error' => $e->getMessage()], 409);
} catch (Throwable $e) {
    error_log('BookMe v4: ' . $e->getMessage());
    json_response(['error' => 'Request failed'], 500);
}
