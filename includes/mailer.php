<?php
/**
 * SuccezoSuite — SMTP Email Sender
 * Works on shared hosting with simple SMTP authentication.
 * Falls back to PHP mail() if no SMTP configured.
 */

require_once __DIR__ . '/smtp-mailer.php';

/** Render email template from DB template name (guarded) */
if (!function_exists('render_email_template')) {
function render_email_template($templateName, $data = [], $adminSettings = []) {
    $siteTitle = htmlspecialchars($adminSettings['siteTitle'] ?? 'SuccezoSuite', ENT_QUOTES, 'UTF-8');
    $primary = htmlspecialchars($adminSettings['primaryColor'] ?? '#2563eb', ENT_QUOTES, 'UTF-8');
    $logo = htmlspecialchars($adminSettings['logo'] ?? '', ENT_QUOTES, 'UTF-8');

    $na = function($k) { return htmlspecialchars($k ?? '', ENT_QUOTES, 'UTF-8'); };

    $content = '';
    switch ($templateName) {
        case 'booking_confirmed':
            $content = "<h2 style='color:#111827;font-size:24px;margin:0 0 16px'>Booking Confirmed</h2>
            <p>Hi <strong>{$na($data['name'])}</strong>,</p>
            <p>Your booking has been confirmed. Here are the details:</p>
            <table style='width:100%;margin:24px 0;border-collapse:collapse'>
                <tr><td style='padding:8px 0;color:#6b7280'>Service</td><td style='padding:8px 0;font-weight:600'>{$na($data['service'])}</td></tr>
                <tr><td style='padding:8px 0;color:#6b7280'>Date</td><td style='padding:8px 0;font-weight:600'>{$na($data['date'])}</td></tr>
                <tr><td style='padding:8px 0;color:#6b7280'>Time</td><td style='padding:8px 0;font-weight:600'>{$na($data['time'])}</td></tr>
            </table>
            <p><a href='{$na($data['link'])}' style='background:$primary;color:#fff;padding:12px 24px;border-radius:8px;text-decoration:none;display:inline-block'>Manage Booking</a></p>";
            break;
        case 'booking_reminder':
            $content = "<h2 style='color:#111827;font-size:24px;margin:0 0 16px'>Reminder: Your appointment is tomorrow</h2>
            <p>Hi <strong>{$na($data['name'])}</strong>,</p>
            <p>This is a reminder about your appointment:</p>
            <p><strong>{$na($data['service'])}</strong> on <strong>{$na($data['date'])}</strong> at <strong>{$na($data['time'])}</strong></p>
            <p>We look forward to seeing you!</p>";
            break;
        case 'booking_cancelled':
            $content = "<h2 style='color:#111827;font-size:24px;margin:0 0 16px'>Booking Cancelled</h2>
            <p>Hi <strong>{$na($data['name'])}</strong>,</p>
            <p>Your booking has been cancelled as requested.</p>";
            break;
        case 'contact_form':
            $content = "<h2 style='color:#111827;font-size:24px;margin:0 0 16px'>New Contact Message</h2>
            <p><strong>{$na($data['name'])}</strong> sent you a message:</p>
            <blockquote style='border-left:3px solid $primary;padding-left:16px;margin:16px 0;color:#374151'>" . nl2br($na($data['message'])) . "</blockquote>
            <p>Email: {$na($data['email'])}<br>Phone: {$na($data['phone'])}</p>";
            break;
        default:
            $content = "<p>" . nl2br($na($data['message'] ?? '')) . "</p>";
    }

    $logoHtml = $logo ? "<img src='$logo' style='height:32px;margin-bottom:8px' alt='" . htmlspecialchars($siteTitle, ENT_QUOTES, 'UTF-8') . "'>" : '';
    return "<!DOCTYPE html><html><head><meta charset='UTF-8'></head>
<body style='margin:0;padding:0;background:#f3f4f6;font-family:system-ui,-apple-system,sans-serif'>
<table width='100%' cellpadding='0' cellspacing='0'><tr><td align='center' style='padding:32px 16px'>
<table width='600' cellpadding='0' cellspacing='0' style='max-width:600px;background:#fff;border-radius:12px;overflow:hidden'>
<tr><td style='background:$primary;padding:24px;text-align:center;color:#fff;font-size:20px;font-weight:700'>" . $logoHtml . " $siteTitle</td></tr>
<tr><td style='padding:32px;color:#374151;line-height:1.6'>$content</td></tr>
<tr><td style='background:#f9fafb;padding:16px;text-align:center;color:#9ca3af;font-size:12px'>Sent by $siteTitle • Powered by SuccezoSuite</td></tr>
</table></td></tr></table></body></html>";
}
}

/** Send email with admin context (guarded - returns admin context) */
if (!function_exists('send_email_with_admin')) {
function send_email_with_admin($adminId, $to, $subject, $templateName, $data = []) {
    $pdo = Database::getConnection();
    $settings = get_admin_settings($adminId);
    $htmlBody = render_email_template($templateName, $data, $settings);

    $mailer = new Mailer($settings);
    $result = $mailer->send($to, $subject, $htmlBody, strip_tags($htmlBody));

    $logId = generate_token(16);
    $status = $result['success'] ? 'sent' : 'failed';
    $stmt = $pdo->prepare("INSERT INTO notification_log (id, admin_id, type, channel, recipient, subject, status, sent_at) VALUES (?,?,?,?,?,?,?,NOW())");
    $stmt->execute([$logId, $adminId, $templateName, 'email', $to, $subject, $status]);
    return $result;
}
}
