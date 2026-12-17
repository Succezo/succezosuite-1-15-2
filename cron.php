<?php
/**
 * BookMe Cron Endpoint — runs scheduled tasks:
 *   - Appointment reminders (1hr + 24hr before)
 *   - Expired hold releases
 *   - Cleanup old logs
 * Call with: GET /cron.php?key=CRON_SECRET
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/notifications.php';
$pdo = Database::getConnection();

$secret = $_SERVER['HTTP_X_CRON_SECRET'] ?? $_GET['key'] ?? '';
$expected = CRON_SECRET !== '' ? CRON_SECRET : get_setting('cron_secret', '', 'global');
if (PHP_SAPI !== 'cli' && (!is_string($secret) || !is_string($expected) || $expected === '' || !hash_equals($expected, $secret))) {
    json_response(['error' => 'Forbidden'], 403);
}

header('Content-Type: application/json');
$results = [];

// V1.2 helpers: cron.php previously called send_notification() / send_whatsapp_message()
// with a signature no loaded file defines, so step 1 fatalled (Error, not Exception)
// and steps 2–6 — including the WhatsApp queue — never ran. These helpers are local
// to cron.php on purpose: other files define send_notification() with different
// signatures, and redefining it here would collide.
if (!function_exists('cron_notify')) {
    // Idempotent: returns true only when a NEW reminder was recorded.
    // Previously every cron run inside the reminder window inserted another
    // notification and re-sent the WhatsApp message. The dedupe key is
    // (admin, reminder kind, message); the message is deterministic for a
    // given booking/service/time, so a repeat run is a no-op.
    function cron_notify(PDO $pdo, string $bookingId, string $type, string $message): bool {
        try {
            $s = $pdo->prepare("SELECT admin_id, customer_id FROM bookings WHERE id=?");
            $s->execute([$bookingId]); $row = $s->fetch();
            $dup = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE admin_id <=> ? AND title = ? AND message = ?");
            $dup->execute([$row['admin_id'] ?? null, $type, $message]);
            if ((int)$dup->fetchColumn() > 0) return false;
            $pdo->prepare("INSERT INTO notifications (id, admin_id, recipient_id, type, title, message) VALUES (?,?,?,?,?,?)")
                ->execute([bin2hex(random_bytes(16)), $row['admin_id'] ?? null, $row['customer_id'] ?? null, 'booking', $type, $message]);
            return true;
        } catch (Throwable $e) { error_log('cron notify failed: ' . $e->getMessage()); return false; }
    }
}
if (!function_exists('cron_whatsapp')) {
    function cron_whatsapp(PDO $pdo, ?string $phone, string $message): bool {
        if (!$phone) return false;
        try {
            if (function_exists('send_whatsapp')) { send_whatsapp($phone, $message); return true; }
            if (class_exists('WhatsApp')) {
                $settings = function_exists('get_admin_settings') ? get_admin_settings('global') : [];
                (new WhatsApp($settings))->send($phone, $message); return true;
            }
        } catch (Throwable $e) { error_log('cron whatsapp failed: ' . $e->getMessage()); }
        return false;
    }
}

// 1. Send appointment reminders (1hr before)
try {
  $stmt = $pdo->prepare("
    SELECT b.*, s.name as service_name, s.duration,
           c.name as customer_name, c.email as customer_email, c.phone as customer_phone,
           st.name as staff_name
    FROM bookings b
    LEFT JOIN services s ON b.service_id = s.id
    LEFT JOIN customers c ON b.customer_id = c.id
    LEFT JOIN staff st ON b.staff_id = st.id
    WHERE b.status = 'confirmed'
      AND CONCAT(b.date, ' ', b.time) BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 2 HOUR)
  ");
  $stmt->execute();
  $reminders = $stmt->fetchAll(PDO::FETCH_ASSOC);
  $count = 0;
  foreach ($reminders as $r) {
    if (!cron_notify($pdo, $r['id'], 'reminder_1hr',
      "Reminder: {$r['service_name']} today at {$r['time']} with {$r['staff_name']}"
    )) continue;
    cron_whatsapp($pdo, $r['customer_phone'] ?: null,
      "📅 Reminder: Your appointment for {$r['service_name']} is today at {$r['time']}. See you then!"
    );
    $count++;
  }
  $results['reminders_1hr'] = $count;
} catch (Throwable $e) { $results['reminders_1hr'] = 'error: '.$e->getMessage(); }

// 2. Send 24hr reminders
try {
  $stmt = $pdo->prepare("
    SELECT b.*, s.name as service_name, st.name as staff_name,
           c.email as customer_email, c.phone as customer_phone
    FROM bookings b
    LEFT JOIN services s ON b.service_id = s.id
    LEFT JOIN staff st ON b.staff_id = st.id
    LEFT JOIN customers c ON b.customer_id = c.id
    WHERE b.status = 'confirmed'
      AND b.date = DATE_ADD(CURDATE(), INTERVAL 1 DAY)
  ");
  $stmt->execute();
  $count = 0;
  foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
    if (cron_notify($pdo, $r['id'], 'reminder_24hr',
      "Reminder: {$r['service_name']} on {$r['date']} at {$r['time']}"
    )) $count++;
  }
  $results['reminders_24hr'] = $count;
} catch (Throwable $e) { $results['reminders_24hr'] = 'error: '.$e->getMessage(); }

// 3. Mark past bookings as completed
try {
  $stmt = $pdo->prepare("
    UPDATE bookings SET status = 'completed'
    WHERE status = 'confirmed'
      AND CONCAT(date, ' ', time) < NOW()
      AND date <= CURDATE()
  ");
  $results['completed'] = $stmt->execute() ? $stmt->rowCount() : 0;
} catch (Throwable $e) { $results['completed'] = 'error: '.$e->getMessage(); }

// 4. Cleanup old logs (>90 days)
try {
  $results['logs_cleaned'] = $pdo->exec("DELETE FROM activity_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY)");
} catch (Throwable $e) { $results['logs_cleaned'] = 'error: '.$e->getMessage(); }

// 5. Cleanup old chat messages (>30 days)
try {
  $results['chat_cleaned'] = $pdo->exec("DELETE FROM chat_messages WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");
} catch (Throwable $e) { $results['chat_cleaned'] = 'error: '.$e->getMessage(); }

// 6. v5: process the WhatsApp queue through the configured provider.
// Unconfigured admins are reported, not failed — see scripts/wa-queue-worker.php.
try {
    require_once __DIR__ . '/includes/bookme-v5.php';
    $waTotals = ['sent' => 0, 'failed' => 0, 'not_configured' => 0];
    $s = $pdo->query("SELECT DISTINCT admin_id FROM bm4_wa_queue WHERE status='queued'");
    foreach (array_column($s->fetchAll(), 'admin_id') as $waAdmin) {
        $waSettings = function_exists('get_admin_settings') ? get_admin_settings((string)$waAdmin) : [];
        $r = BookMeV5::processWaQueue($pdo, (string)$waAdmin, $waSettings);
        $waTotals['sent'] += $r['sent']; $waTotals['failed'] += $r['failed']; $waTotals['not_configured'] += $r['not_configured'];
    }
    $results['whatsapp_queue'] = $waTotals;
} catch (Throwable $e) { $results['whatsapp_queue'] = 'skipped: ' . $e->getMessage(); }

// 7. V1.14: subscription billing — previously subscriptions only billed when an
// admin clicked "Run billing" in the UI, so a due subscription could sit
// uncharged indefinitely. billingRun() is idempotent per day (it advances
// next_charge_date inside the same transaction as the charge insert), and it
// records charges as 'due' only — never 'paid' — so cron can never mark
// money as received. One admin's failure must not stop the others.
try {
    require_once __DIR__ . '/includes/bookme-11.php';
    $subTotal = 0; $subErrors = 0;
    $admins = $pdo->query("SELECT id FROM admins")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($admins as $subAdmin) {
        try { $subTotal += BookMe11::billingRun($pdo, (string)$subAdmin); }
        catch (Throwable $e) { $subErrors++; error_log('BookMe cron subscriptions ' . $subAdmin . ': ' . $e->getMessage()); }
    }
    $results['subscription_charges'] = $subTotal;
    $results['subscription_errors'] = $subErrors;
} catch (Throwable $e) { $results['subscription_charges'] = 'skipped: ' . $e->getMessage(); }

echo json_encode(['success' => true, 'results' => $results, 'timestamp' => date('Y-m-d H:i:s')]);
