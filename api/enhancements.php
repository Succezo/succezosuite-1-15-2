<?php
/**
 * BookMe v3 — enhancements API (additive; v2 APIs untouched).
 *
 * GET (no auth needed for public reads, same pattern as api/bookings.php):
 *   ?action=smart-slots&service_id=&date=&staff_id=
 *   ?action=package-quote&service_id=&sessions=&package_price=
 *   ?action=deposit&price=&percent=20
 * GET (admin only):
 *   ?action=extras            — waitlist / pending reviews / avg rating / loyalty
 *   ?action=waitlist          — waiting entries for this admin
 *   ?action=reviews&status=pending
 * POST (public, CSRF + rate limit via guard_public_booking):
 *   action=waitlist, action=review
 * POST/PATCH (admin only, CSRF via guard_api):
 *   action=reschedule, action=cancel, action=note, action=loyalty
 *
 * JSON in, JSON out. Errors are 400/403/404/409, never a stack trace.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/security_guard.php';
require_once __DIR__ . '/../includes/bookme-v3.php';
require_once __DIR__ . '/../includes/bookme-v5.php';

header('Content-Type: application/json; charset=utf-8');
if (function_exists('cors')) cors();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') { http_response_code(204); exit; }

$pdo = Database::getConnection();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? ($_POST['action'] ?? '');
$input = get_json_input();
if (!is_array($input)) $input = [];
foreach ($_POST as $k => $v) if (!isset($input[$k])) $input[$k] = $v;

try {
    if ($method === 'GET') {
        if ($action === 'smart-slots') {
            $slots = BookMeV3::smartSlots($pdo, (string)($_GET['service_id'] ?? ''), (string)($_GET['date'] ?? ''), (string)($_GET['staff_id'] ?? ''));
            json_response(['slots' => $slots]);
        }
        if ($action === 'package-quote') {
            require_once __DIR__ . '/../includes/booking.php';
            $service = BookingService::service($pdo, (string)($_GET['service_id'] ?? ''));
            $sessions = max(1, (int)($_GET['sessions'] ?? 5));
            $price = (float)($_GET['package_price'] ?? 0);
            $single = (float)($service['price'] ?? 0);
            json_response(['service' => $service['name'] ?? '', 'single_price' => $single, 'sessions' => $sessions, 'package_price' => $price, 'saving' => BookMeV3::packageSaving($single, $sessions, $price), 'deposit' => BookMeV3::depositFor($price)]);
        }
        if ($action === 'deposit') {
            json_response(['price' => (float)($_GET['price'] ?? 0), 'percent' => (float)($_GET['percent'] ?? 20), 'deposit' => BookMeV3::depositFor((float)($_GET['price'] ?? 0), (float)($_GET['percent'] ?? 20))]);
        }
        // Everything below needs an admin session.
        $user = require_auth();
        if ($action === 'extras') json_response(BookMeV3::dashboardExtras($pdo, (string)$user['id']));
        if ($action === 'waitlist') {
            BookMeV3::ensureTables($pdo);
            $s = $pdo->prepare("SELECT * FROM bm3d_waitlist WHERE admin_id=? AND status='waiting' ORDER BY preferred_date, created_at LIMIT 100");
            $s->execute([(string)$user['id']]); json_response(['waitlist' => $s->fetchAll()]);
        }
        if ($action === 'reviews') {
            BookMeV3::ensureTables($pdo);
            $status = in_array($_GET['status'] ?? 'pending', ['pending', 'approved', 'hidden'], true) ? $_GET['status'] : 'pending';
            $s = $pdo->prepare("SELECT * FROM bm3d_reviews WHERE admin_id=? AND status=? ORDER BY created_at DESC LIMIT 100");
            $s->execute([(string)$user['id'], $status]); json_response(['reviews' => $s->fetchAll()]);
        }
        json_response(['error' => 'Unknown action'], 404);
    }

    if ($method === 'POST' && in_array($action, ['waitlist', 'review'], true)) {
        guard_public_booking();
        check_rate_limit('v3:' . ($_SERVER['REMOTE_ADDR'] ?? '?'), 10, 60);
        if ($action === 'waitlist') {
            // The service itself tells us the owning admin — never trust the client.
            require_once __DIR__ . '/../includes/booking.php';
            $service = BookingService::service($pdo, (string)($input['service_id'] ?? ''));
            $input['admin_id'] = $service['admin_id'];
            json_response(BookMeV3::addToWaitlist($pdo, $input), 201);
        }
        require_once __DIR__ . '/../includes/booking.php';
        $service = BookingService::service($pdo, (string)($input['service_id'] ?? ''));
        $input['admin_id'] = $service['admin_id'];
        json_response(BookMeV3::addReview($pdo, $input), 201);
    }

    if (in_array($method, ['POST', 'PATCH'], true)) {
        $user = require_auth();
        guard_api();
        $bookingId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($input['id'] ?? $input['booking_id'] ?? ''));
        if ($action === 'review-moderate') {
            require_once __DIR__ . '/../includes/bookme-v3.php';
            BookMeV3::ensureTables($pdo);
            json_response(BookMeV5::moderateReview($pdo, (string)$user['id'], (string)($input['id'] ?? ''), (string)($input['status'] ?? '')));
        }
        if ($action === 'note') {
            $id = BookMeV3::addCustomerNote($pdo, (string)$user['id'], (string)($input['customer_email'] ?? ''), (string)($input['kind'] ?? 'note'), (string)($input['note'] ?? ''), (string)$user['id']);
            json_response(['id' => $id], 201);
        }
        if ($action === 'loyalty') {
            $total = BookMeV3::addLoyalty($pdo, (string)$user['id'], (string)($input['customer_email'] ?? ''), $input['customer_name'] ?? null, (float)($input['amount'] ?? 0));
            json_response(['points' => $total]);
        }
        if ($bookingId === '') json_response(['error' => 'Booking id is required'], 400);
        $own = $pdo->prepare("SELECT * FROM bookings WHERE id=? AND admin_id=?");
        $own->execute([$bookingId, $user['id']]);
        $booking = $own->fetch();
        if (!$booking) json_response(['error' => 'Booking not found'], 404);

        if ($action === 'reschedule') {
            $date = (string)($input['date'] ?? ''); $time = (string)($input['time'] ?? $input['time_slot'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $time === '') json_response(['error' => 'A valid date and time are required'], 400);
            require_once __DIR__ . '/../includes/booking.php';
            BookingService::reschedule($pdo, $booking, $date, $time);
            BookMeV3::recordHistory($pdo, ['booking_id' => $bookingId, 'admin_id' => $user['id'], 'action' => 'rescheduled', 'old_date' => $booking['date'] ?? null, 'old_time' => $booking['time_slot'] ?? $booking['time'] ?? null, 'new_date' => $date, 'new_time' => $time, 'reason' => $input['reason'] ?? null, 'actor' => (string)$user['id']]);
            json_response(['success' => true, 'date' => $date, 'time' => $time]);
        }
        if ($action === 'cancel') {
            if (in_array($booking['status'] ?? '', ['completed', 'cancelled'], true)) json_response(['error' => 'This booking is already ' . $booking['status'] . ' and cannot be cancelled'], 409);
            try {
                $pdo->prepare("UPDATE bookings SET status='cancelled', cancelled_at=NOW() WHERE id=? AND admin_id=?")->execute([$bookingId, $user['id']]);
            } catch (Throwable) {
                $pdo->prepare("UPDATE bookings SET status='cancelled' WHERE id=? AND admin_id=?")->execute([$bookingId, $user['id']]);
            }
            BookMeV3::recordHistory($pdo, ['booking_id' => $bookingId, 'admin_id' => $user['id'], 'action' => 'cancelled', 'old_date' => $booking['date'] ?? null, 'old_time' => $booking['time_slot'] ?? $booking['time'] ?? null, 'reason' => $input['reason'] ?? null, 'actor' => (string)$user['id']]);
            json_response(['success' => true]);
        }
        json_response(['error' => 'Unknown action'], 404);
    }
    json_response(['error' => 'Method not allowed'], 405);
} catch (InvalidArgumentException $e) {
    json_response(['error' => $e->getMessage()], 400);
} catch (DomainException $e) {
    json_response(['error' => $e->getMessage()], 409);
} catch (Throwable $e) {
    error_log('BookMe v3 enhancements: ' . $e->getMessage());
    json_response(['error' => 'Request failed'], 500);
}
