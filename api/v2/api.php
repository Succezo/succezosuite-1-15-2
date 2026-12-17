<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") { http_response_code(204); exit; }

require_once __DIR__ . "/../../includes/functions.php";
require_once __DIR__ . "/../../includes/security.php";
require_once __DIR__ . "/../../includes/landing.php";
require_once __DIR__ . '/../../includes/content-policy.php';
require_once __DIR__ . "/../../includes/notifications.php";
require_once __DIR__ . "/../../includes/whatsapp.php";

$pdo = Database::getConnection();
if (!$pdo) { http_response_code(503); echo json_encode(["error" => "Database error"]); exit; }

$in = json_decode(file_get_contents("php://input"), true) ?: $_POST ?: [];
$endpoint = sanitize($in["endpoint"] ?? "");
$action = sanitize($in["action"] ?? "");

require_once __DIR__ . '/../../includes/security_guard.php';
require_once __DIR__ . '/../../includes/booking.php';
$publicRequest = ($endpoint === 'availability')
    || ($endpoint === 'bookings' && in_array($action, ['create', 'create_booking', 'submit-booking', 'list_slots'], true))
    || (in_array($endpoint, ['leads', 'forms'], true) && in_array($action, ['create', 'submit', 'submit-contact'], true));
$authUser = !$publicRequest ? require_auth() : null;
if ($publicRequest) guard_public_booking(); else guard_api();
if (!$publicRequest && $_SERVER['REQUEST_METHOD'] === 'POST' && function_exists('check_rate_limit')) check_rate_limit('v2:' . $authUser['id'], 120, 60);

try {
    if ($endpoint === 'availability' || ($endpoint === 'bookings' && $action === 'list_slots')) {
        $slots = BookingService::slots($pdo, (string)($in['service_id'] ?? ''), (string)($in['date'] ?? ''), (string)($in['staff_id'] ?? ''));
        json_response(['slots'=>array_map(static fn($time) => ['time'=>$time, 'available'=>true], $slots)]);
    }
    if ($endpoint === 'bookings' && in_array($action, ['create', 'create_booking', 'submit-booking'], true)) {
        check_rate_limit('booking:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 10, 60);
        json_response(BookingService::create($pdo, $in), 201);
    }
    if (in_array($endpoint, ['leads', 'forms'], true) && in_array($action, ['create', 'submit', 'submit-contact'], true)) {
        check_rate_limit('contact:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 10, 60);
        $name = trim((string)($in['name'] ?? ''));
        $email = trim((string)($in['email'] ?? ''));
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) json_response(['error'=>'Name and valid email are required'], 400);
        $pageId = $in['page_id'] ?? null;
        $stmt = $pdo->prepare("SELECT admin_id FROM landing_pages WHERE id = ? AND status = 'published'");
        $stmt->execute([$pageId]); $owner = $stmt->fetchColumn();
        if (!$owner) $owner = $pdo->query("SELECT id FROM admins WHERE role IN ('admin','super_admin') AND deleted_at IS NULL ORDER BY created_at LIMIT 1")->fetchColumn();
        if (!$owner) json_response(['error'=>'Site is not configured'], 503);
        $id = generate_token();
        $pdo->prepare("INSERT INTO contacts (id, admin_id, name, email, phone, message, source) VALUES (?, ?, ?, ?, ?, ?, 'website')")
            ->execute([$id, $owner, substr($name,0,100), $email, substr((string)($in['phone'] ?? ''),0,30), substr((string)($in['message'] ?? ''),0,4000)]);
        json_response(['success'=>true, 'id'=>$id], 201);
    }
} catch (InvalidArgumentException $exception) {
    json_response(['error'=>$exception->getMessage()], 400);
} catch (DomainException $exception) {
    json_response(['error'=>$exception->getMessage()], 409);
} catch (Throwable $exception) {
    error_log('Public API: ' . $exception->getMessage());
    json_response(['error'=>'Request failed'], 500);
}

$user = require_auth();



try {
    if ($endpoint === "pages" || $endpoint === "landing_pages") {
        switch ($action) {
            case "create_landing":
            case "create_page":
                $id = generate_token(16);
                $title = sanitize($in["title"] ?? "Untitled");
                $slug = sanitize($in["slug"] ?? slugify($title));
                $adminId = $user["id"] ?? "system";
                $blockData = $in['blocks'] ?? [];
                if (is_string($blockData)) $blockData = json_decode($blockData, true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($blockData)) json_response(['error'=>'Blocks must be an array'],400);
                $blocks = json_encode($blockData, JSON_THROW_ON_ERROR);
                $customCss = (string)($in['custom_css'] ?? '');
                $themeData = $in['theme'] ?? new stdClass();
                if (is_string($themeData)) $themeData = json_decode($themeData, false, 512, JSON_THROW_ON_ERROR);
                $theme = json_encode($themeData, JSON_THROW_ON_ERROR);
                if (!empty($in["publish"])) { $status = "published"; $publishedAt = date("Y-m-d H:i:s"); }
                else { $status = "draft"; $publishedAt = null; }
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("INSERT INTO landing_pages (id, title, slug, blocks, custom_css, theme, status, is_published, published_at, admin_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$id, $title, $slug, $blocks, $customCss, $theme, $status, !empty($in["publish"]) ? 1 : 0, $publishedAt, $adminId]);
                if (!empty($in['publish'])) assert_publication($pdo, $id, $adminId);
                $pdo->commit();
                json_response(["success" => true, "id" => $id, "slug" => $slug]);
                break;

            case "update_landing":
            case "update_page":
                $id = sanitize($in["id"] ?? "");
                if (!$id) json_response(["error" => "Missing id"], 400);
                $sets = []; $params = [];
                $map = ["title", "slug", "description", "blocks", "custom_css", "theme", "seo_title", "seo_description", "og_image"];
                foreach ($map as $k) {
                    if (array_key_exists($k, $in)) { $sets[] = "$k = ?"; $params[] = is_array($in[$k]) ? json_encode($in[$k]) : $in[$k]; }
                }
                if (!empty($in["publish"])) { assert_publication($pdo, $id, $user['id'], $in); $sets[] = "status = 'published', is_published = 1, published_at = NOW()"; }
                if (!$sets) json_response(['error'=>'No changes supplied'],400);
                $params[] = $id; $params[] = $user['id'];
                $pdo->prepare("UPDATE landing_pages SET " . implode(", ", $sets) . " WHERE id = ? AND admin_id = ?")->execute($params);
                json_response(["success" => true]);
                break;

            case "publish":
                $id = sanitize($in["id"] ?? "");
                assert_publication($pdo, $id, $user['id']);
                $pdo->prepare("UPDATE landing_pages SET is_published = 1, status = 'published', published_at = NOW() WHERE id = ? AND admin_id = ?")->execute([$id, $user['id']]);
                json_response(["success" => true]);
                break;

            case "unpublish":
                $id = sanitize($in["id"] ?? "");
                $pdo->prepare("UPDATE landing_pages SET is_published = 0, status = 'draft' WHERE id = ? AND admin_id = ?")->execute([$id, $user['id']]);
                json_response(["success" => true]);
                break;

            case "delete":
                $id = sanitize($in["id"] ?? "");
                $stmt = $pdo->prepare("UPDATE landing_pages SET deleted_at = NOW() WHERE id = ? AND admin_id = ? AND deleted_at IS NULL");
                $stmt->execute([$id, $user['id']]);
                if ($stmt->rowCount() === 0) json_response(["error" => "Page not found"], 404);
                json_response(["success" => true]);
                break;

            case "list":
                $adminId = $user["id"] ?? null;
                $q = "SELECT * FROM landing_pages WHERE deleted_at IS NULL";
                $params = [];
                if ($adminId) { $q .= " AND admin_id = ?"; $params[] = $adminId; }
                $q .= " ORDER BY updated_at DESC";
                $stmt = $pdo->prepare($q); $stmt->execute($params); $pages = $stmt->fetchAll();
                foreach ($pages as &$p) {
                    if ($p["blocks"]) $p["blocks_count"] = count(json_decode($p["blocks"], true) ?: []);
                    else $p["blocks_count"] = 0;
                    $p["pub_url"] = ($p["is_published"] ? "/p/" . $p["slug"] : "");
                }
                json_response(["pages" => $pages]);
                break;

            case "get":
                $id = sanitize($in["id"] ?? "");
                $slug = sanitize($in["slug"] ?? "");
                $stmt = $pdo->prepare('SELECT * FROM landing_pages WHERE ' . ($slug ? 'slug' : 'id') . ' = ? AND admin_id = ? AND deleted_at IS NULL');
                $stmt->execute([$slug ?: $id, $user['id']]); $page = $stmt->fetch();
                json_response(["page" => $page]);
                break;

            default:
                json_response(["error" => "Unknown action", "endpoint" => $endpoint, "action" => $action], 400);
        }
    }

    if ($endpoint === 'bookings') {
        if ($action === 'list') {
            $stmt = $pdo->prepare('SELECT * FROM bookings WHERE admin_id = ? AND deleted_at IS NULL ORDER BY date DESC, time_slot DESC'); // V1.4 correction: bookings.deleted_at EXISTS (schema_current.sql); V1.2 wrongly removed this filter, re-surfacing soft-deleted bookings.
            $stmt->execute([$user['id']]); json_response(['bookings'=>$stmt->fetchAll()]);
        }
        if ($action === 'cancel') {
            $stmt = $pdo->prepare("UPDATE bookings SET status = 'cancelled', cancelled_at = NOW() WHERE id = ? AND admin_id = ?");
            $stmt->execute([$in['id'] ?? '', $user['id']]); json_response(['success'=>$stmt->rowCount() > 0]);
        }
    }

    // ============ WHATSAPP ============
    if ($endpoint === "whatsapp") {
        if ($action === "send_message") {
            $phone = sanitize($in["phone"] ?? "");
            $message = sanitize($in["message"] ?? "");
            if (!$phone) json_response(["error" => "Phone required"], 400);
            if (function_exists("send_whatsapp")) {
                $r = send_whatsapp($phone, $message);
                json_response(["success" => true, "result" => $r]);
            } else {
                json_response(["success" => false, "note" => "WhatsApp API not configured. Connect via Integrations panel."]);
            }
        }
        if ($action === "send_reminder") {
            $bookingId = sanitize($in["booking_id"] ?? "");
            // V1.2 fix: ->execute() returns bool (so $pdo->fetch() fatalled) and
            // booking_date/start_time do not exist (real columns: date/time_slot).
            // V1.4: reminder was unscoped — any admin could trigger a WhatsApp to any business's customer.
            $stmt = $pdo->prepare("SELECT b.*, c.name as c_name, c.phone as c_phone FROM bookings b LEFT JOIN customers c ON b.customer_id = c.id WHERE b.id = ? AND b.admin_id = ?");
            $stmt->execute([$bookingId, $user['id']]); $booking = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$booking) json_response(["error" => "Booking not found"], 404);
            $when = ($booking["date"] ?? '') . ' ' . ($booking["time_slot"] ?? $booking["time"] ?? '');
            $msg = "Reminder: Your appointment is on " . date("F j, Y", strtotime($booking["date"] ?? 'now')) . " at " . ($booking["time_slot"] ?? $booking["time"] ?? '') . ". Reply to confirm or cancel.";
            $phone = $booking["c_phone"] ?: ($booking["customer_phone"] ?? $booking["visitor_phone"] ?? '');
            if (!$phone) json_response(["success" => false, "note" => "No phone number on this booking"], 400);
            if (function_exists("send_whatsapp")) { send_whatsapp($phone, $msg); json_response(["success" => true]); }
            json_response(["success" => false, "note" => "WhatsApp API not configured. Connect via Integrations panel."], 503);
        }
        if ($action === "webhook") {
            $data = file_get_contents("php://input");
            $entry = json_decode($data, true);
            if ($entry) {
                $stmt = $pdo->prepare("INSERT INTO chat_messages (id, phone, direction, body, meta) VALUES (?, ?, 'inbound', ?, ?)");
                $stmt->execute([generate_token(16), "", json_encode($entry), $data]);
                json_response(["success" => true]);
            }
            json_response(["success" => true]);
        }
        if ($action === "config") {
            require_role(['admin','super_admin']);
            if ($_SERVER["REQUEST_METHOD"] === "POST") {
                $cfg = ["access_token" => sanitize($in["access_token"] ?? ""), "phone_id" => sanitize($in["phone_id"] ?? ""), "verify_token" => sanitize($in["verify_token"] ?? ""), "base_url" => sanitize($in["base_url"] ?? "https://graph.facebook.com/v19.0")];
                set_setting($pdo, "whatsapp_access_token", $cfg["access_token"],$user['id']);
                set_setting($pdo, "whatsapp_phone_id", $cfg["phone_id"],$user['id']);
                set_setting($pdo, "whatsapp_verify_token", $cfg["verify_token"],$user['id']);
                set_setting($pdo, "whatsapp_base_url", $cfg["base_url"],$user['id']);
                json_response(["success" => true]);
            }
            $cfg = [
                "access_token" => get_setting("whatsapp_access_token", ""),
                "phone_id" => get_setting("whatsapp_phone_id", ""),
                "verify_token" => get_setting("whatsapp_verify_token", ""),
                "base_url" => get_setting("whatsapp_base_url", "https://graph.facebook.com/v19.0"),
            ];
            json_response(["config" => $cfg]);
        }
    }

    // ============ MEETINGS ============
    if ($endpoint === "meetings") {
        if ($action === "schedule") {
            $bookingId = sanitize($in["booking_id"] ?? "");
            $type = sanitize($in["meet_type"] ?? "video_call");
            $scheduled = sanitize($in["scheduled_at"] ?? "");
            $staffId = $in["staff_id"] ?? null;
            $meetingId = generate_token(16);
            $link = "/meeting.php?m=" . $meetingId;
            if ($type === "google_meet") $link = "https://meet.google.com/" . strtoupper(substr($meetingId, 0, 3) . "-" . substr($meetingId, 3, 4) . "-" . substr($meetingId, 7, 3));
            // V1.4: the old code reused the INSERT statement to fetch the booking
            // (execute with 1 param for 6 placeholders -> fatal, meeting created
            // but no response), then treated the statement object as the booking
            // row, and emailed EVERY admin in the system.
            $booking = null;
            if ($bookingId) {
                $bs = $pdo->prepare("SELECT b.*, c.name as c_name, c.email as c_email, c.phone as c_phone FROM bookings b LEFT JOIN customers c ON b.customer_id = c.id WHERE b.id = ? AND b.admin_id = ?");
                $bs->execute([$bookingId, $user['id']]); $booking = $bs->fetch(PDO::FETCH_ASSOC);
                if (!$booking) json_response(["error" => "Booking not found for this business"], 404);
            }
            $meetingAdmin = $booking['admin_id'] ?? $user['id'];
            $stmt = $pdo->prepare("INSERT INTO meetings (id, booking_id, staff_id, meet_type, meeting_url, status, scheduled_at, duration_minutes, admin_id) VALUES (?, ?, ?, ?, ?, 'scheduled', ?, 60, ?)");
            $stmt->execute([$meetingId, $bookingId, $staffId, $type, $link, $scheduled, $meetingAdmin]);
            if ($booking) {
                $pdo->prepare("UPDATE bookings SET meeting_id = ?, staff_id = ? WHERE id = ? AND admin_id = ?")->execute([$meetingId, $staffId, $bookingId, $user['id']]);
                // Notify only this business's admin (in-app + email) and the customer.
                $adminEmail = $pdo->prepare("SELECT email FROM admins WHERE id = ?"); $adminEmail->execute([$meetingAdmin]); $adminEmail = $adminEmail->fetchColumn();
                if ($adminEmail) notify_meeting_invited($pdo, $meetingId, $adminEmail, $booking["c_name"] ?: "Admin", $link, (string)$meetingAdmin);
                if ($booking["c_email"]) notify_meeting_invited($pdo, $meetingId, $booking["c_email"], "Customer", $link, (string)$meetingAdmin);
                if (function_exists("send_whatsapp") && $booking["c_phone"]) send_whatsapp($booking["c_phone"], "Your meeting has been scheduled. Join here: " . $link);
            }
            json_response(["success" => true, "meeting_id" => $meetingId, "link" => $link]);
        }
        if ($action === "start") {
            $id = sanitize($in["id"] ?? "");
            // V1.4: was unscoped AND used ->execute()->fetch() (fatal, $pdo has no fetch()).
            $stmt = $pdo->prepare("UPDATE meetings SET status = 'active', started_at = NOW() WHERE id = ? AND admin_id = ?");
            $stmt->execute([$id, $user['id']]);
            if ($stmt->rowCount() === 0) json_response(["error" => "Meeting not found"], 404);
            $ms = $pdo->prepare("SELECT meeting_url FROM meetings WHERE id = ? AND admin_id = ?"); $ms->execute([$id, $user['id']]); $m = $ms->fetch(PDO::FETCH_ASSOC);
            json_response(["success" => true, "link" => $m["meeting_url"] ?? ""]);
        }
        if ($action === "end") {
            $id = sanitize($in["id"] ?? "");
            $pdo->prepare("UPDATE meetings SET status = 'completed', ended_at = NOW() WHERE id = ? AND admin_id = ?")->execute([$id, $user['id']]);
            json_response(["success" => true]);
        }
        if ($action === "reschedule") {
            $id = sanitize($in["id"] ?? "");
            $newDate = sanitize($in["scheduled_at"] ?? "");
            // V1.4: was unscoped — any logged-in user could reschedule any meeting.
            $stmt = $pdo->prepare("UPDATE meetings SET scheduled_at = ? WHERE id = ? AND admin_id = ?"); $stmt->execute([$newDate, $id, $user['id']]);
            if ($stmt->rowCount() === 0) json_response(["error" => "Meeting not found"], 404);
            json_response(["success" => true]);
        }
    }

    // ============ FORMS ============
    if ($endpoint === "forms") {
        if ($action === "submit") {
            $formId = sanitize($in["form_id"] ?? "");
            $name = sanitize($in["name"] ?? "");
            $email = sanitize($in["email"] ?? "");
            $phone = sanitize($in["phone"] ?? "");
            $message = sanitize($in["message"] ?? "");
            $submissionId = generate_token(16);
            $pdo->prepare("INSERT INTO form_submissions (id, form_id, name, email, phone, message, submitted_at) VALUES (?, ?, ?, ?, ?, ?, NOW())")->execute([$submissionId, $formId, $name, $email, $phone, $message]);
            // Notify admin
            notify_form_submission($pdo, $formId, $name, $email, $message);
            // WhatsApp if phone given
            if (function_exists("send_whatsapp") && $phone) {
                send_whatsapp($phone, "Hi " . $name . "! We received your message. We'll get back to you shortly.");
            }
            json_response(["success" => true, "id" => $submissionId]);
        }
        if ($action === "list") {
            $stmt = $pdo->prepare("SELECT s.* FROM form_submissions s LEFT JOIN forms f ON f.id=s.form_id WHERE s.admin_id=? OR (s.admin_id IS NULL AND f.admin_id=?) ORDER BY s.submitted_at DESC LIMIT 200");
            $stmt->execute([$user['id'],$user['id']]);
            json_response(["submissions" => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        }
    }

    // ============ CONTACTS ============
    if ($endpoint === "contacts") {
        if ($action === "submit") {
            $name = sanitize($in["name"] ?? "");
            $email = sanitize($in["email"] ?? "");
            $phone = sanitize($in["phone"] ?? "");
            $subject = sanitize($in["subject"] ?? "");
            $message = sanitize($in["message"] ?? "");
            $id = generate_token(16);
            $pdo->prepare("INSERT INTO form_submissions (id, form_id, name, email, phone, message, admin_id, submitted_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())")->execute([$id, "contact", $name, $email, $phone, $subject . " | " . $message,$user['id']]);
            json_response(["success" => true]);
        }
    }

    // ============ NOTIFICATIONS ============
    if ($endpoint === "notifications") {
        if ($action === "list") {
            $stmt = $pdo->prepare("SELECT * FROM notifications WHERE admin_id=? ORDER BY created_at DESC LIMIT 100"); $stmt->execute([$user['id']]);
            json_response(["notifications" => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        }
        if ($action === "unread_count") {
            $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM notifications WHERE is_read = 0 AND admin_id = ?");
            $stmt->execute([$user["id"] ?? ""]);
            json_response(["count" => $stmt->fetchColumn()]);
        }
        if ($action === "mark_read") {
            $id = sanitize($in["id"] ?? "");
            $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND admin_id = ?")->execute([$id, $user['id']]);
            json_response(["success" => true]);
        }
    }

    
    // ============ THEMES ============
    if ($endpoint === "themes") {
        if ($action === "list") {
            $themesFile = __DIR__ . "/../../data/themes.php";
            $themes = file_exists($themesFile) ? require $themesFile : [];
            json_response(["themes" => $themes]);
        }
        if ($action === "apply") {
            $slug = preg_replace('/[^a-z0-9-]/', '', $in["slug"] ?? "");
            $themesFile = __DIR__ . "/../../data/themes.php";
            $themes = file_exists($themesFile) ? require $themesFile : [];
            if (!isset($themes[$slug])) json_response(["error" => "Invalid theme"], 400);
            $t = $themes[$slug];
            $userId = $user["id"] ?? "";
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("SELECT value FROM settings WHERE key_name='active_industry' AND admin_id=?");
                $stmt->execute([$userId]);
                if ($stmt->fetch()) {
                    $pdo->prepare("UPDATE settings SET value=? WHERE key_name='active_industry' AND admin_id=?")->execute([$slug, $userId]);
                } else {
                    $pdo->prepare("INSERT INTO settings (key_name, value, admin_id) VALUES ('active_industry',?,?)")->execute([$slug, $userId]);
                }
                $created = 0;
                foreach ($t["services"] ?? [] as $svc) {
                    // Idempotent, matching the Industry Themes view (V1.7):
                    // re-applying a theme must not duplicate its services.
                    $dup = $pdo->prepare("SELECT COUNT(*) FROM services WHERE admin_id = ? AND name = ? AND deleted_at IS NULL");
                    $dup->execute([$userId, $svc["name"]]);
                    if ((int)$dup->fetchColumn() > 0) continue;
                    $sid = bin2hex(random_bytes(16));
                    $pdo->prepare("INSERT INTO services (id, admin_id, name, duration, price, is_active, created_at) VALUES (?,?,?,?,?,1,NOW())")
                        ->execute([$sid, $userId, $svc["name"], $svc["duration"], $svc["price"]]);
                    $created++;
                }
                $pdo->commit();
                json_response(["success" => true, "theme" => $t, "services_created" => $created]);
            } catch (Exception $e) {
                $pdo->rollBack();
                error_log('Theme apply failed: ' . $e->getMessage());
                json_response(["error" => "Theme could not be applied"], 500);
            }
        }
    }

    
    json_response(['error'=>'Invalid endpoint or action'], 400);
} catch (DomainException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_response(['error'=>$exception->getMessage()], 422);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('API v2: ' . $exception->getMessage());
    json_response(['error'=>'Request failed'], 500);
}
