<?php
/**
 * BookMe v6 — High-end integration layer, ADDITIVE ONLY.
 *
 * Non-damage rule for this release (the user explicitly required it):
 *  - No v2/v3/v4/v5 logic file is edited. Every v6 behaviour lives in
 *    includes/bookme-v6.php, api/v6.php, views/integrations_plus.php,
 *    database/schema_v6.sql and css/bookme-v6.css (all new files).
 *  - The only edits to existing files are two wiring lines: one nav item
 *    in templates/layout.php (+ its CSS link) and one entry in the
 *    $allowedViews list in admin.php. The diff in docs/history/UPGRADE_V6.md proves it.
 *  - v6 never writes to the existing `integrations` table, never flips its
 *    is_active flag, never overwrites its api_key/webhook_url, and never
 *    mutates bookings/orders/payments. It reads that table (read-only) only
 *    to report what is already there — honestly.
 *
 * Audit findings that shaped v6 (see docs/history/UPGRADE_V6.md for file evidence):
 *  - The old Integrations screen marks a provider "Connected" as soon as
 *    its modal is saved, without any verification, and its modal claims
 *    credentials are "encrypted" while the legacy integrations handler (removed in 1.14.2)
 *    stores api_key in a plain column. v6 therefore uses four honest
 *    states: not_configured / configured_unverified / verified / failed —
 *    and never claims encryption it does not provide.
 *  - The old sync_calendar posts booking rows to a webhook URL, counts
 *    them as synced without checking the HTTP result, and uses column
 *    names (booking_date/start_time) that do not match the bookings table
 *    (date/time_slot). v6 does not reuse that path; it has its own
 *    dispatcher with a delivery log and HTTP-result checking.
 *  - Google/Microsoft calendar classes already exist and are real, but
 *    they need an OAuth access token that the old connect flow never
 *    obtains. v6 therefore does NOT claim "calendar sync works" — it
 *    provides (a) no-OAuth calendar links that work today, and
 *    (b) a readiness check that tells you exactly what is missing
 *    (OAuth token) before any sync is attempted.
 */
declare(strict_types=1);

final class BookMeV6
{
    public static function newId(): string { return bin2hex(random_bytes(16)); }

    // ============================ REGISTRY ============================
    /** Provider catalogue: what v6 can do, what it needs, and what it will NOT claim. */
    public static function providers(): array
    {
        return [
            'webhook' => ['name' => 'Custom Webhook / Zapier / Make', 'category' => 'automation', 'fields' => ['webhook_url', 'secret'], 'needs' => 'A receiving URL (Zapier webhook, Make scenario, or your own endpoint).', 'can' => 'Signed JSON events for bookings, orders, customers and payments.'],
            'slack' => ['name' => 'Slack', 'category' => 'communication', 'fields' => ['webhook_url'], 'needs' => 'A Slack Incoming Webhook URL for one channel.', 'can' => 'Post a message on booking/order events, plus an explicit test message.'],
            'twilio_sms' => ['name' => 'Twilio SMS', 'category' => 'communication', 'fields' => ['account_sid', 'auth_token', 'from_number'], 'needs' => 'Twilio Account SID, Auth Token and a Twilio phone number.', 'can' => 'Send SMS notifications (separate from Twilio WhatsApp, which v2 already has).'],
            'google_calendar' => ['name' => 'Google Calendar', 'category' => 'calendar', 'fields' => ['access_token'], 'needs' => 'An OAuth access token from the existing Google flow in Settings (client id/secret alone are not enough).', 'can' => 'No-OAuth “Add to Google Calendar” links today; API event creation only once a token is present (see readiness check).'],
            'outlook_calendar' => ['name' => 'Outlook / Microsoft 365 Calendar', 'category' => 'calendar', 'fields' => ['access_token'], 'needs' => 'An OAuth access token from the existing Microsoft flow in Settings.', 'can' => 'No-OAuth “Add to Outlook” links today; API event creation only once a token is present.'],
            'razorpay' => ['name' => 'Razorpay (webhook verification)', 'category' => 'payments', 'fields' => ['webhook_secret'], 'needs' => 'The webhook secret from your Razorpay dashboard (already in Settings).', 'can' => 'Verify incoming Razorpay webhook signatures and log them. It does NOT change order status by itself.'],
            'stripe' => ['name' => 'Stripe (webhook verification)', 'category' => 'payments', 'fields' => ['webhook_secret'], 'needs' => 'The Stripe webhook signing secret (whsec_…).', 'can' => 'Verify timestamped Stripe signatures (v1) with a 5-minute tolerance and log them. No order mutation.'],
            'shiprocket' => ['name' => 'Shiprocket (tracking)', 'category' => 'shipments', 'fields' => ['api_token'], 'needs' => 'A Shiprocket API token, or nothing at all for the public tracking link.', 'can' => 'Public tracking link without a token; API status lookup with a token.'],
            'delhivery' => ['name' => 'Delhivery (tracking)', 'category' => 'shipments', 'fields' => ['api_token'], 'needs' => 'A Delhivery API token, or nothing at all for the public tracking link.', 'can' => 'Public tracking link without a token; API status lookup with a token.'],
            'crm_webhook' => ['name' => 'CRM Sync (HubSpot-style webhook)', 'category' => 'crm', 'fields' => ['webhook_url', 'secret'], 'needs' => 'A CRM webhook / workflow URL that accepts JSON contacts and deals.', 'can' => 'Send a mapped contact + deal payload for a booking or order. This is a generic webhook, not a certified HubSpot/Salesforce app.'],
            'sheets_csv' => ['name' => 'Google Sheets (CSV export)', 'category' => 'storage', 'fields' => [], 'needs' => 'Nothing — it uses the v5 CSV export format.', 'can' => 'A Sheets-ready CSV you can import. It does NOT write to Sheets via API (that needs OAuth); claiming otherwise would be false.'],
            'clarity_analytics' => ['name' => 'Analytics (Clarity / GA / Meta Pixel)', 'category' => 'analytics', 'fields' => ['tracking_id'], 'needs' => 'Your Clarity project id, GA measurement id, or Meta Pixel id.', 'can' => 'Generate the exact snippet to paste into your page. v6 does not auto-inject it into v2 pages (that would risk breaking them).'],
        ];
    }

    public static function statusFor(string $provider, array $config, ?string $lastTest): string
    {
        $fields = self::providers()[$provider]['fields'] ?? [];
        foreach ($fields as $f) if (empty($config[$f])) return 'not_configured';
        if ($lastTest === 'verified') return 'verified';
        if ($lastTest === 'failed') return 'failed';
        return 'configured_unverified';
    }

    public static function maskSecret(string $value): string
    {
        if ($value === '') return '';
        if (strlen($value) <= 8) return '••••';
        return substr($value, 0, 4) . '••••' . substr($value, -4);
    }

    /** Read-only view of the OLD integrations table: never writes, never flips is_active. */
    public static function legacyIntegrations(PDO $pdo, string $adminId): array
    {
        try {
            $s = $pdo->prepare("SELECT provider, type, is_active, last_sync FROM integrations WHERE admin_id=? ORDER BY provider");
            $s->execute([$adminId]);
            $rows = $s->fetchAll();
            foreach ($rows as &$r) {
                $r['v6_status'] = $r['is_active'] ? 'configured_unverified' : 'not_configured';
                $r['v6_note'] = 'Legacy row — v6 reports it, it does not verify it and does not change it. Use the v6 test button to verify.';
            }
            return $rows;
        } catch (Throwable) { return []; }
    }

    // ============================ TABLES ============================
    public static function ensureTables(PDO $pdo): void
    {
        $file = __DIR__ . '/../database/schema_v6.sql';
        if (!is_file($file)) return;
        $sql = file_get_contents($file);
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
            if (str_starts_with($stmt, '--')) continue;
            try { $pdo->exec($stmt); } catch (Throwable) {}
        }
    }

    public static function saveIntegration(PDO $pdo, string $adminId, string $provider, array $config, bool $enabled = true): string
    {
        if (!isset(self::providers()[$provider])) throw new InvalidArgumentException('Unknown provider.');
        self::ensureTables($pdo);
        $s = $pdo->prepare("SELECT id FROM bm6_integrations WHERE admin_id=? AND provider=?");
        $s->execute([$adminId, $provider]);
        $existing = $s->fetchColumn();
        $json = json_encode($config, JSON_UNESCAPED_SLASHES);
        if ($existing) {
            $pdo->prepare("UPDATE bm6_integrations SET config_json=?, enabled=? WHERE id=?")->execute([$json, $enabled ? 1 : 0, $existing]);
            return (string)$existing;
        }
        $id = self::newId();
        $pdo->prepare("INSERT INTO bm6_integrations (id, admin_id, provider, config_json, enabled) VALUES (?,?,?,?,?)")->execute([$id, $adminId, $provider, $json, $enabled ? 1 : 0]);
        return $id;
    }

    /** Masked read: secrets are never returned in full by any v6 API. */
    public static function listIntegrations(PDO $pdo, string $adminId): array
    {
        try {
            $s = $pdo->prepare("SELECT id, provider, config_json, enabled, last_test, last_test_at FROM bm6_integrations WHERE admin_id=? ORDER BY provider");
            $s->execute([$adminId]);
            $out = [];
            foreach ($s->fetchAll() as $row) {
                $cfg = json_decode($row['config_json'] ?? '{}', true) ?: [];
                $masked = [];
                foreach ($cfg as $k => $v) $masked[$k] = str_contains($k, 'url') || $k === 'from_number' || $k === 'tracking_id' ? $v : self::maskSecret((string)$v);
                $row['config_masked'] = $masked;
                unset($row['config_json']);
                $row['status'] = $row['enabled'] ? self::statusFor($row['provider'], $cfg, $row['last_test']) : 'disabled';
                $out[] = $row;
            }
            return $out;
        } catch (Throwable) { return []; }
    }

    public static function getIntegration(PDO $pdo, string $adminId, string $provider): ?array
    {
        try {
            $s = $pdo->prepare("SELECT * FROM bm6_integrations WHERE admin_id=? AND provider=? AND enabled=1");
            $s->execute([$adminId, $provider]);
            $row = $s->fetch();
            if (!$row) return null;
            $row['config'] = json_decode($row['config_json'] ?? '{}', true) ?: [];
            return $row;
        } catch (Throwable) { return null; }
    }

    // ============================ EVENT PAYLOADS ============================
    public static function eventPayload(string $eventType, array $entity): array
    {
        return [
            'event' => $eventType,
            'source' => 'bookme',
            'sent_at' => gmdate('c'),
            'booking' => $eventType === 'booking' ? $entity : null,
            'order' => $eventType === 'order' ? $entity : null,
            'customer' => $eventType === 'customer' ? $entity : null,
            // CRM mapping: a flat contact + deal shape that HubSpot-style
            // workflow webhooks accept, alongside the full entity above.
            'crm' => [
                'contact' => ['name' => $entity['customer_name'] ?? $entity['name'] ?? '', 'email' => $entity['customer_email'] ?? $entity['email'] ?? '', 'phone' => $entity['customer_phone'] ?? $entity['phone'] ?? ''],
                'deal' => ['name' => ($entity['service_name'] ?? $entity['order_number'] ?? 'SuccezoSuite') . ' — ' . $eventType, 'amount' => $entity['total'] ?? $entity['price'] ?? 0, 'status' => $entity['status'] ?? ''],
            ],
        ];
    }

    public static function signPayload(string $payloadJson, string $secret): string
    {
        return 'sha256=' . hash_hmac('sha256', $payloadJson, $secret);
    }

    /** Default HTTP sender (curl). Tests inject their own callable. */
    public static function httpPost(string $url, string $json, array $headers = []): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $json, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $headers)]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        return ['ok' => $code >= 200 && $code < 300, 'status' => $code, 'body' => substr((string)$body, 0, 1000), 'error' => $err];
    }

    /**
     * Dispatch one event to every enabled webhook-type integration for this
     * admin (webhook, crm_webhook). Each attempt is logged in bm6_deliveries
     * with its real HTTP result — unlike the old sync, a failed POST is
     * recorded as failed, never counted as synced.
     */
    public static function dispatchEvent(PDO $pdo, string $adminId, string $eventType, array $entity, ?callable $http = null): array
    {
        self::ensureTables($pdo);
        $payload = self::eventPayload($eventType, $entity);
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $results = [];
        try {
            $s = $pdo->prepare("SELECT * FROM bm6_integrations WHERE admin_id=? AND enabled=1 AND provider IN ('webhook','crm_webhook')");
            $s->execute([$adminId]);
            $targets = $s->fetchAll();
        } catch (Throwable) { $targets = []; }
        foreach ($targets as $t) {
            $cfg = json_decode($t['config_json'] ?? '{}', true) ?: [];
            $url = (string)($cfg['webhook_url'] ?? '');
            if ($url === '' || !str_starts_with($url, 'https://')) { $results[] = ['provider' => $t['provider'], 'status' => 'skipped', 'reason' => 'No https webhook URL configured.']; continue; }
            $headers = !empty($cfg['secret']) ? ['X-BookMe-Signature: ' . self::signPayload($json, (string)$cfg['secret'])] : [];
            $res = $http ? $http($url, $json, $headers) : self::httpPost($url, $json, $headers);
            $status = !empty($res['ok']) ? 'sent' : 'failed';
            try {
                $pdo->prepare("INSERT INTO bm6_deliveries (id, admin_id, provider, event_type, payload_json, status, http_status, response_snippet) VALUES (?,?,?,?,?,?,?,?)")
                    ->execute([self::newId(), $adminId, $t['provider'], $eventType, $json, $status, (int)($res['status'] ?? 0), substr((string)($res['body'] ?? $res['error'] ?? ''), 0, 500)]);
            } catch (Throwable) {}
            $results[] = ['provider' => $t['provider'], 'status' => $status, 'http_status' => (int)($res['status'] ?? 0)];
        }
        return $results;
    }

    public static function slackMessage(string $eventType, array $entity): array
    {
        $title = match ($eventType) {
            'booking.created' => '📅 New booking',
            'booking.cancelled' => '❌ Booking cancelled',
            'order.paid' => '💰 Order paid',
            default => '🔔 BookMe event: ' . $eventType,
        };
        $lines = [$title];
        if (!empty($entity['customer_name'])) $lines[] = 'Customer: ' . $entity['customer_name'];
        if (!empty($entity['service_name'])) $lines[] = 'Service: ' . $entity['service_name'];
        if (!empty($entity['date'])) $lines[] = 'Date: ' . $entity['date'] . ' ' . ($entity['time_slot'] ?? $entity['time'] ?? '');
        if (!empty($entity['total'])) $lines[] = 'Total: ' . $entity['total'];
        return ['text' => implode("\n", $lines)];
    }

    public static function sendSlack(PDO $pdo, string $adminId, string $eventType, array $entity, ?callable $http = null): array
    {
        $int = self::getIntegration($pdo, $adminId, 'slack');
        if (!$int || empty($int['config']['webhook_url'])) return ['status' => 'not_configured'];
        $json = json_encode(self::slackMessage($eventType, $entity), JSON_UNESCAPED_SLASHES);
        $res = $http ? $http((string)$int['config']['webhook_url'], $json, []) : self::httpPost((string)$int['config']['webhook_url'], $json, []);
        self::ensureTables($pdo);
        try { $pdo->prepare("INSERT INTO bm6_deliveries (id, admin_id, provider, event_type, payload_json, status, http_status) VALUES (?,?,?,?,?,?,?)")->execute([self::newId(), $adminId, 'slack', $eventType, $json, !empty($res['ok']) ? 'sent' : 'failed', (int)($res['status'] ?? 0)]); } catch (Throwable) {}
        return ['status' => !empty($res['ok']) ? 'sent' : 'failed', 'http_status' => (int)($res['status'] ?? 0)];
    }

    // ============================ CALENDAR LINKS (no OAuth needed) ============================
    public static function googleCalendarUrl(array $booking): string
    {
        $start = self::toIcsDateTime((string)($booking['date'] ?? ''), (string)($booking['time_slot'] ?? $booking['time'] ?? '09:00'));
        $duration = (int)($booking['duration'] ?? 60);
        $end = gmdate('Ymd\THis\Z', strtotime($start) + $duration * 60);
        $params = ['action' => 'TEMPLATE', 'text' => $booking['service_name'] ?? 'Booking', 'dates' => $start . '/' . $end, 'details' => 'Booking ' . ($booking['id'] ?? '') . ' — ' . ($booking['customer_name'] ?? ''), 'location' => $booking['location'] ?? ''];
        return 'https://calendar.google.com/calendar/render?' . http_build_query($params);
    }

    public static function outlookCalendarUrl(array $booking): string
    {
        $start = self::toIcsDateTime((string)($booking['date'] ?? ''), (string)($booking['time_slot'] ?? $booking['time'] ?? '09:00'));
        $duration = (int)($booking['duration'] ?? 60);
        $end = gmdate('Ymd\THis\Z', strtotime($start) + $duration * 60);
        $params = ['path' => '/calendar/action/compose', 'rru' => 'addevent', 'subject' => $booking['service_name'] ?? 'Booking', 'startdt' => $start, 'enddt' => $end, 'body' => 'Booking ' . ($booking['id'] ?? '') . ' — ' . ($booking['customer_name'] ?? '')];
        return 'https://outlook.live.com/calendar/0/deeplink/compose?' . http_build_query($params);
    }

    private static function toIcsDateTime(string $date, string $time): string
    {
        $ts = strtotime(trim($date . ' ' . $time));
        return $ts ? gmdate('Ymd\THis\Z', $ts) : gmdate('Ymd\THis\Z');
    }

    public static function calendarReadiness(array $settings, ?array $googleInt, ?array $msInt): array
    {
        return [
            'google_links' => ['ready' => true, 'note' => 'Add-to-Google links work without OAuth.'],
            'google_api' => ['ready' => !empty($googleInt['config']['access_token']), 'note' => !empty($googleInt['config']['access_token']) ? 'Access token present.' : 'Missing: OAuth access token. Client id/secret in Settings are not a token — complete the Google OAuth flow first.'],
            'outlook_api' => ['ready' => !empty($msInt['config']['access_token']), 'note' => !empty($msInt['config']['access_token']) ? 'Access token present.' : 'Missing: OAuth access token. Complete the Microsoft OAuth flow first.'],
            'google_oauth_configured' => !empty($settings['google_client_id']) && !empty($settings['google_client_secret']),
            'microsoft_oauth_configured' => !empty($settings['ms_client_id']) && !empty($settings['ms_client_secret']),
        ];
    }

    // ============================ PAYMENT WEBHOOK VERIFICATION (pure, log-only) ============================
    public static function verifyRazorpay(string $body, string $signature, string $secret): bool
    {
        if ($secret === '' || $signature === '') return false;
        return hash_equals(hash_hmac('sha256', $body, $secret), $signature);
    }

    /** Stripe: header "t=...,v1=..." — v1 is HMAC-SHA256 of "t.payload". */
    public static function verifyStripe(string $body, string $header, string $secret, int $toleranceSeconds = 300, ?int $now = null): bool
    {
        if ($secret === '' || $header === '') return false;
        $parts = [];
        foreach (explode(',', $header) as $pair) { [$k, $v] = array_pad(explode('=', trim($pair), 2), 2, ''); $parts[$k][] = $v; }
        $t = (int)($parts['t'][0] ?? 0);
        if ($t === 0) return false;
        $now ??= time();
        if (abs($now - $t) > $toleranceSeconds) return false;
        $expected = hash_hmac('sha256', $t . '.' . $body, $secret);
        foreach ($parts['v1'] ?? [] as $sig) if (hash_equals($expected, $sig)) return true;
        return false;
    }

    // ============================ SHIPMENT TRACKING ============================
    public static function trackingUrl(string $courier, string $trackingId): string
    {
        $id = urlencode($trackingId);
        return match (strtolower($courier)) {
            'shiprocket' => "https://shiprocket.co/tracking/$id",
            'delhivery' => "https://www.delhivery.com/track/package/$id",
            'bluedart' => "https://www.bluedart.com/trackdartresult?tracking=$id",
            'indiapost' => "https://www.indiapost.gov.in/_layouts/15/dop.portal.tracking/trackconsignment.aspx?consignment=$id",
            default => '',
        };
    }

    /** Normalise a courier's raw status into BookMe's internal set. */
    public static function mapShipmentStatus(string $courier, string $raw): string
    {
        $r = strtolower($raw);
        if (str_contains($r, 'deliver')) return 'delivered';
        if (str_contains($r, 'transit') || str_contains($r, 'shipped') || str_contains($r, 'dispatched')) return 'in_transit';
        if (str_contains($r, 'pick') || str_contains($r, 'booked') || str_contains($r, 'manifest')) return 'picked_up';
        if (str_contains($r, 'return') || str_contains($r, 'rto')) return 'returned';
        if (str_contains($r, 'cancel')) return 'cancelled';
        if (str_contains($r, 'lost') || str_contains($r, 'damage')) return 'exception';
        return 'unknown';
    }

    // ============================ TWILIO SMS (injected HTTP in tests) ============================
    public static function sendTwilioSms(array $config, string $to, string $body, ?callable $http = null): array
    {
        $sid = (string)($config['account_sid'] ?? '');
        $token = (string)($config['auth_token'] ?? '');
        $from = (string)($config['from_number'] ?? '');
        if ($sid === '' || $token === '' || $from === '') return ['status' => 'not_configured'];
        $digits = preg_replace('/[^0-9+]/', '', $to);
        if (strlen($digits) < 7) return ['status' => 'invalid_phone'];
        if ($http) return $http("https://api.twilio.com/2010-04-01/Accounts/$sid/Messages.json", json_encode(['To' => $digits, 'From' => $from, 'Body' => $body]), ['Authorization: Basic ' . base64_encode("$sid:$token")]);
        $ch = curl_init("https://api.twilio.com/2010-04-01/Accounts/" . urlencode($sid) . "/Messages.json");
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['To' => $digits, 'From' => $from, 'Body' => $body]), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_USERPWD => "$sid:$token"]);
        $resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return ['status' => $code >= 200 && $code < 300 ? 'sent' : 'failed', 'http_status' => $code, 'body' => substr((string)$resp, 0, 500)];
    }

    // ============================ ANALYTICS SNIPPET (generated, not injected) ============================
    public static function analyticsSnippet(string $kind, string $id): string
    {
        $id = htmlspecialchars($id, ENT_QUOTES);
        if ($kind === 'clarity') return "<script>(function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};t=l.createElement(r);t.async=1;t.src='https://www.clarity.ms/tag/'+i;y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);})(window,document,'clarity','script','$id');</script>";
        if ($kind === 'ga') return "<script async src='https://www.googletagmanager.com/gtag/js?id=$id'></script><script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)};gtag('js',new Date());gtag('config','$id');</script>";
        if ($kind === 'meta') return "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','$id');fbq('track','PageView');</script>";
        return '';
    }
}
