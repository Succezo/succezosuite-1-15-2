<?php
/**
 * SuccezoSuite — Bookings API
 * Handles creation, slot calculation, status updates, and reminders.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/security_guard.php';
require_once __DIR__ . '/../includes/env.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/whatsapp.php';

header('Content-Type: application/json; charset=utf-8');
cors();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

$pdo = Database::getConnection();
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

require_once __DIR__ . '/../includes/booking.php';
try {
    if ($method === 'GET') {
        json_response(['slots'=>BookingService::slots($pdo, (string)($_GET['service_id'] ?? ''), (string)($_GET['date'] ?? ''), (string)($_GET['staff_id'] ?? ''))]);
    }
    if ($method === 'POST' && $action === '') {
        guard_public_booking();
        check_rate_limit('booking:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 10, 60);
        json_response(BookingService::create($pdo, get_json_input()), 201);
    }
} catch (InvalidArgumentException $exception) { json_response(['error'=>$exception->getMessage()], 400); }
catch (DomainException $exception) { json_response(['error'=>$exception->getMessage()], 409); }
catch (Throwable $exception) { error_log($exception->getMessage()); json_response(['error'=>'Booking request failed'], 500); }

// PATCH - update booking status (AUTH REQUIRED)
if ($method === 'PATCH') {
    $user = require_auth();
guard_api();
    if (function_exists('check_rate_limit')) check_rate_limit('bookings:' . $user['id'], 120, 60);

    $input = get_json_input();
    if (empty($input['id']) || empty($input['status'])) json_response(['success' => false, 'error' => 'id and status required'], 400);

    $bookingId = preg_replace("/[^a-zA-Z0-9_-]/", "", $input['id']);
    $allowed = ['confirmed', 'completed', 'cancelled', 'no_show', 'pending'];
    if (!in_array($input['status'], $allowed)) json_response(['success' => false, 'error' => 'Invalid status'], 400);

    // Verify ownership
    $own = $pdo->prepare("SELECT id, admin_id, status FROM bookings WHERE id = ?");
    $own->execute([$bookingId]);
    $booking = $own->fetch();
    if (!$booking) json_response(['success' => false, 'error' => 'Not found'], 404);
    if ($booking['admin_id'] !== $user['id']) json_response(['success' => false, 'error' => 'Forbidden'], 403);
    try { BookingService::assertTransition((string)$booking['status'], (string)$input['status']); }
    catch (DomainException $e) { json_response(['success' => false, 'error' => $e->getMessage()], 409); }

    $setTimeField = '';
    switch ($input['status']) {
        case 'confirmed': $setTimeField = 'confirmed_at = NOW()'; break;
        case 'completed': $setTimeField = 'completed_at = NOW()'; break;
        case 'cancelled': $setTimeField = 'cancelled_at = NOW()'; break;
    }

    $sql = "UPDATE bookings SET status = ?" . ($setTimeField ? ", " . $setTimeField : "") . " WHERE id = ? AND admin_id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$input['status'], $bookingId, $user['id']]);

    json_response(['success' => true]);
}

json_response(['success' => false, 'error' => 'Method not allowed'], 405);
