<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/security_guard.php';
guard_public_booking();
$method = $_SERVER['REQUEST_METHOD'];
$pdo = Database::getConnection();

if ($method === 'POST') {
    $action = $_POST['action'] ?? '';
    $pageId = $_POST['page_id'] ?? null;
    if (!$pageId) json_response(['error' => 'page_id required'], 400);

    // Spam check
    check_rate_limit('form:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 5, 600);
    if (!empty($_POST['honeypot'])) { json_response(['message' => 'OK']); }

    switch ($action) {
        case 'submit-contact':
            $id = generate_token(16);
            $name = sanitize($_POST['name'] ?? '');
            $email = sanitize($_POST['email'] ?? '');
            $phone = sanitize($_POST['phone'] ?? '');
            $message = sanitize($_POST['message'] ?? '');
            $stmt = $pdo->prepare("INSERT INTO contacts (id, admin_id, page_id, name, email, phone, message, ip_address) VALUES (?,?,?,?,?,?,?,?)");
            $stmt->execute([$id, get_page_admin($pdo, $pageId), $pageId, $name, $email, $phone, $message, $_SERVER['REMOTE_ADDR'] ?? '']);
            send_notification($pdo, $pageId, 'New Contact', "$name submitted a contact form.");
            json_response(['message' => 'Contact submitted'], 201);

        case 'submit-booking':
            require_once __DIR__ . '/../includes/booking.php';
            try { json_response(BookingService::create($pdo, $_POST), 201); }
            catch (InvalidArgumentException $exception) { json_response(['error'=>$exception->getMessage()],400); }
            catch (DomainException $exception) { json_response(['error'=>$exception->getMessage()],409); }
            // 1.14.3: the pre-BookingService direct INSERT that used to sit
            // here was unreachable (json_response() exits on every path
            // above) and is removed; BookingService::create() is the only
            // booking writer, including its intake-question validation.

        case 'submit-lead':
            $id = generate_token(16);
            $stmt = $pdo->prepare("INSERT INTO contacts (id, admin_id, page_id, name, email, phone, source) VALUES (?,?,?,?,?,?,?)");
            $stmt->execute([$id, get_page_admin($pdo, $pageId), $pageId, sanitize($_POST['name'] ?? ''), sanitize($_POST['email'] ?? ''), sanitize($_POST['phone'] ?? ''), 'lead_capture']);
            send_notification($pdo, $pageId, 'New Lead', sanitize($_POST['name'] ?? '') . ' submitted a lead form.');
            json_response(['message' => 'Lead submitted'], 201);

        case 'chat-message':
            $sessionId = $_POST['session_id'] ?? '';
            $visitorName = sanitize($_POST['visitor_name'] ?? 'Visitor');
            $visitorEmail = sanitize($_POST['visitor_email'] ?? '');
            $visitorPhone = sanitize($_POST['visitor_phone'] ?? '');
            $message = sanitize($_POST['message'] ?? '');
            if (!$sessionId) {
                $sessionId = generate_token(16);
                $pdo->prepare("INSERT INTO chat_sessions (id, page_id, visitor_name, visitor_email, visitor_phone) VALUES (?,?,?,?,?)")->execute([$sessionId, $pageId, $visitorName, $visitorEmail, $visitorPhone]);
            } else {
                // A supplied session must exist and belong to this page: without
                // this, any holder of a session token could post into another
                // visitor's conversation, and unknown ids created orphan messages.
                $chk = $pdo->prepare("SELECT page_id FROM chat_sessions WHERE id=?"); $chk->execute([$sessionId]); $ownerPage = $chk->fetchColumn();
                if ($ownerPage === false || (string)$ownerPage !== (string)$pageId) json_response(['error' => 'Invalid chat session'], 400);
            }
            $pdo->prepare("INSERT INTO chat_messages (id, session_id, sender_type, message) VALUES (?,?, 'visitor', ?)")->execute([generate_token(16), $sessionId, $message]);
            $pdo->prepare("UPDATE chat_sessions SET updated_at = NOW() WHERE id = ?")->execute([$sessionId]);
            send_notification($pdo, $pageId, 'New Chat Message', "$visitorName: $message");
            json_response(['session_id' => $sessionId, 'message' => 'Sent'], 201);
    }
    json_response(['error' => 'Unknown action'], 400);
}

if ($method === 'GET' && isset($_GET['load_availability'])) {
    $pageId = $_GET['page_id'] ?? '';
    $date = $_GET['date'] ?? date('Y-m-d');
    $serviceId = $_GET['service_id'] ?? null;
    $svc = $pdo->prepare("SELECT duration FROM services WHERE id = ?"); $svc->execute([$serviceId]);
    $duration = $svc->fetchColumn() ?: 30;
    $staffList = $pdo->prepare("SELECT s.*, GROUP_CONCAT(ss.day_of_week) as days, GROUP_CONCAT(ss.start_time) as starts, GROUP_CONCAT(ss.end_time) as ends FROM staff s LEFT JOIN staff_schedules ss ON s.id = ss.staff_id WHERE s.page_id = ? AND s.is_active = 1 GROUP BY s.id");
    $staffList->execute([$pageId]);
    $booked = $pdo->prepare("SELECT time_slot, staff_id, COUNT(*) as c FROM bookings WHERE page_id = ? AND date = ? AND status NOT IN ('cancelled','no_show') GROUP BY time_slot, staff_id");
    $booked->execute([$pageId, $date]);
    $bookedMap = [];
    while ($row = $booked->fetch()) $bookedMap[$row['staff_id'] . ':' . $row['time_slot']] = (int)$row['c'];
    $day = (int)date('w', strtotime($date)); $slots = [];
    foreach ($staffList as $s) {
        $days = explode(',', $s['days'] ?? '');
        $starts = explode(',', $s['starts'] ?? '');
        $ends = explode(',', $s['ends'] ?? '');
        $idx = array_search((string)$day, $days);
        if ($idx === false || $idx === null) continue;
        $start = strtotime($starts[$idx] ?? '09:00'); $end = strtotime($ends[$idx] ?? '17:00');
        for ($t = $start; $t < $end - ($duration * 60); $t += 1800) {
            $slot = date('H:i', $t); $key = $s['id'] . ':' . $slot;
            if (isset($bookedMap[$key]) && $bookedMap[$key] >= ($s['max_attendees'] ?: 1)) continue;
            $slots[] = $slot;
        }
    }
    json_response(['slots' => array_values(array_unique($slots))]);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['service_fields'])) {
    // Public by design: intake questions are shown to visitors before booking.
    // Only the questions themselves are returned — never admin data.
    require_once __DIR__ . '/../includes/bookme-15.php';
    json_response(['fields' => BookMe15::publicFields($pdo, (string)$_GET['service_fields'])]);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['chat_messages'])) {
    $sessionId = $_GET['chat_messages'];
    $stmt = $pdo->prepare("SELECT * FROM chat_messages WHERE session_id = ? ORDER BY created_at ASC LIMIT 50");
    $stmt->execute([$sessionId]);
    json_response(['messages' => $stmt->fetchAll()]);
}

json_response(['error' => 'Not found'], 404);

function get_page_admin($pdo, $pageId) {
    $stmt = $pdo->prepare("SELECT admin_id FROM pages WHERE id = ?");
    $stmt->execute([$pageId]);
    return $stmt->fetchColumn() ?: '';
}

function send_notification($pdo, $pageId, $title, $message) {
    $adminId = get_page_admin($pdo, $pageId);
    if (!$adminId) return;
    $pdo->prepare("INSERT INTO notifications (id, admin_id, type, title, message) VALUES (?,?,?,?,?)")->execute([generate_token(16), $adminId, 'booking', $title, $message]);
    // Email
    $stmt = $pdo->prepare("SELECT a.email, s.value AS site_name FROM admins a JOIN settings s ON s.admin_id = a.id OR s.admin_id = 'global' WHERE a.id = ? AND s.key_name = 'site_name' LIMIT 1");
    $stmt->execute([$adminId]);
    $row = $stmt->fetch();
    if ($row) { send_email($row['email'], "[{$row['site_name']}] $title", "<p>$message</p>"); }
    // WhatsApp
    $wa = $pdo->prepare("SELECT value FROM settings WHERE admin_id = ? AND key_name = 'whatsapp_number'");
    $wa->execute([$adminId]);
    if ($waNum = $wa->fetchColumn()) send_whatsapp($waNum, "$title: $message");
}
