<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/booking.php';
try {
    $slots = BookingService::slots(Database::getConnection(), (string)($_GET['service_id'] ?? ''), (string)($_GET['date'] ?? date('Y-m-d')), (string)($_GET['staff_id'] ?? ''));
    json_response(['slots'=>$slots]);
} catch (InvalidArgumentException $exception) { json_response(['error'=>$exception->getMessage()], 400); }
