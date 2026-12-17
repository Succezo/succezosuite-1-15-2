<?php
/**
 * BookMe V1.1 — Business 360 API (admin only, read-only).
 * GET ?action=summary → the same aggregate the Business 360 view renders.
 * No writes, no secrets, no customer data beyond counts and top names.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/security_guard.php';
require_once __DIR__ . '/../includes/bookme-v5.php';
require_once __DIR__ . '/../includes/bookme-v6.php';
require_once __DIR__ . '/../includes/bookme-360.php';

header('Content-Type: application/json; charset=utf-8');
try {
    $user = require_auth();
    $pdo = Database::getConnection();
    $settings = function_exists('get_admin_settings') ? get_admin_settings((string)$user['id']) : [];
    json_response(BookMe360::aggregate($pdo, (string)$user['id'], $settings));
} catch (Throwable $e) {
    error_log('BookMe 360: ' . $e->getMessage());
    json_response(['error' => 'Could not load Business 360'], 500);
}
