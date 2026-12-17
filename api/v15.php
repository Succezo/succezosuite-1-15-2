<?php
/**
 * SuccezoSuite 1.14.3 API — flow customization (Tier 2).
 * Authenticated admin actions (POST requires CSRF via guard_api()).
 * The public booking form reads a service's questions through the public
 * fields endpoint in api/public.php, not through this file.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/security_guard.php';
require_once __DIR__ . '/../includes/bookme-15.php';

header('Content-Type: application/json; charset=utf-8');
$pdo = Database::getConnection();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? ($_POST['action'] ?? '');
$input = get_json_input(); if (!is_array($input)) $input = [];
foreach ($_POST as $k => $v) if (!isset($input[$k])) $input[$k] = $v;

try {
    guard_api();
    $user = require_auth();
    $adminId = (string)$user['id'];
    if (!in_array($user['role'] ?? '', ['admin', 'super_admin'], true)) json_response(['error' => 'Admin only'], 403);
    if ($method === 'POST' && function_exists('check_rate_limit')) check_rate_limit('v15:' . $adminId, 120, 60);
    BookMe15::ensureTables($pdo);

    if ($method === 'GET') {
        switch ($action) {
            case 'fields': json_response(['fields' => BookMe15::listFields($pdo, $adminId, (string)($_GET['service_id'] ?? ''))]);
            case 'booking-answers': json_response(['answers' => BookMe15::answersForBooking($pdo, $adminId, (string)($_GET['booking_id'] ?? ''))]);
            default: json_response(['error' => 'Unknown action'], 404);
        }
    }

    if ($method !== 'POST') { header('Allow: GET, POST'); json_response(['error' => 'Method not allowed'], 405); }
    switch ($action) {
        case 'field-save': {
            $id = BookMe15::saveField($pdo, $adminId, (string)($input['service_id'] ?? ''), $input, !empty($input['id']) ? (string)$input['id'] : null);
            json_response(['id' => $id], 201);
        }
        case 'field-deactivate': {
            $ok = BookMe15::deactivateField($pdo, $adminId, (string)($input['id'] ?? ''));
            if (!$ok) json_response(['error' => 'Field not found, or already inactive'], 404);
            json_response(['deactivated' => true]);
        }
        default: json_response(['error' => 'Unknown action'], 404);
    }
} catch (InvalidArgumentException $e) { json_response(['error' => $e->getMessage()], 400);
} catch (DomainException $e) { json_response(['error' => $e->getMessage()], 409);
} catch (Throwable $e) { error_log('API v15: ' . $e->getMessage()); json_response(['error' => 'Request failed'], 500); }
