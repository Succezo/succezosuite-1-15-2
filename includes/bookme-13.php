<?php
/**
 * BookMe V1.3 — remaining-gap features (see docs/history/FEATURES_AND_GAPS_V13.md).
 * Pure, testable helpers in one class; HTTP is always injectable so the
 * test suite never calls a live provider. Nothing here auto-mutates an
 * order: webhook application is explicit, amount-matched and idempotent.
 */
declare(strict_types=1);

final class BookMe13
{
    // ---------------- TOTP (RFC 6238, SHA-1, 30s step, ±1 window) ----------------
    public static function totpSecret(int $bytes = 20): string
    {
        // Proper base32 encoding (20 bytes -> 32 chars), not a modulo mapping.
        $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $raw = random_bytes($bytes); $bits = '';
        for ($i = 0; $i < strlen($raw); $i++) $bits .= str_pad(decbin(ord($raw[$i])), 8, '0', STR_PAD_LEFT);
        $out = '';
        for ($i = 0; $i < strlen($bits); $i += 5) $out .= $chars[bindec(str_pad(substr($bits, $i, 5), 5, '0'))];
        return $out;
    }

    public static function base32Decode(string $input): string
    {
        $input = strtoupper(preg_replace('/[^A-Z2-7]/', '', $input) ?? '');
        $map = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        for ($i = 0; $i < strlen($input); $i++) $bits .= str_pad(decbin(strpos($map, $input[$i])), 5, '0', STR_PAD_LEFT);
        $out = '';
        for ($i = 0; $i + 8 <= strlen($bits); $i += 8) $out .= chr(bindec(substr($bits, $i, 8)));
        return $out;
    }

    public static function totpCode(string $secret, int $time, int $digits = 6): string
    {
        $key = self::base32Decode($secret);
        $counter = pack('N*', 0, (int)floor($time / 30));
        $hash = hash_hmac('sha1', $counter, $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $code = ((ord($hash[$offset]) & 0x7f) << 24) | ((ord($hash[$offset + 1]) & 0xff) << 16) | ((ord($hash[$offset + 2]) & 0xff) << 8) | (ord($hash[$offset + 3]) & 0xff);
        return str_pad((string)($code % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    public static function verifyTotp(string $secret, string $code, ?int $now = null, int $window = 1): bool
    {
        $code = preg_replace('/\D/', '', $code) ?? '';
        if (strlen($code) !== 6) return false;
        $now = $now ?? time();
        for ($w = -$window; $w <= $window; $w++) {
            if (hash_equals(self::totpCode($secret, $now + $w * 30), $code)) return true;
        }
        return false;
    }

    public static function otpauthUrl(string $secret, string $account, string $issuer = 'SuccezoSuite'): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account) . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
    }

    public static function backupCodes(int $count = 8): array
    {
        $codes = [];
        for ($i = 0; $i < $count; $i++) $codes[] = strtoupper(bin2hex(random_bytes(4)));
        return $codes;
    }

    // ---------------- Live FX (public rate API, admin rate is the fallback) ----------------
    public static function parseFxRates(string $json, string $base = 'USD'): ?array
    {
        $data = json_decode($json, true);
        if (!is_array($data) || empty($data['rates']) || !is_array($data['rates'])) return null;
        return ['base' => $base, 'date' => $data['date'] ?? null, 'rates' => $data['rates']];
    }

    public static function fetchFxRates(string $base, ?callable $http = null): ?array
    {
        $url = 'https://api.exchangerate-api.com/v4/latest/' . rawurlencode(strtoupper($base));
        if ($http) { $raw = $http($url); return is_string($raw) ? self::parseFxRates($raw, strtoupper($base)) : null; }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5]);
        $raw = curl_exec($ch); curl_close($ch);
        return is_string($raw) ? self::parseFxRates($raw, strtoupper($base)) : null;
    }

    // ---------------- Gateway live check (Razorpay: credentials → live API, not a demo) ----------------
    public static function checkRazorpay(string $keyId, string $keySecret, ?callable $http = null): array
    {
        if ($keyId === '' || $keySecret === '') return ['verified' => false, 'error' => 'Razorpay key ID / secret not configured'];
        $url = 'https://api.razorpay.com/v1/payments?count=1';
        if ($http) { $r = $http($url, $keyId, $keySecret); return $r; }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_USERPWD => $keyId . ':' . $keySecret]);
        $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code >= 200 && $code < 300) return ['verified' => true, 'http_status' => $code];
        return ['verified' => false, 'http_status' => $code, 'error' => 'Razorpay rejected the credentials (check key ID/secret and live vs test mode)'];
    }

    // ---------------- Live calendar sync ----------------
    public static function calendarEventPayload(array $booking): array
    {
        $date = (string)($booking['date'] ?? '');
        $time = (string)($booking['time_slot'] ?? $booking['time'] ?? '09:00');
        $duration = max(5, (int)($booking['duration'] ?? 60));
        $start = $date . 'T' . substr($time, 0, 5) . ':00';
        $endTs = strtotime($start . ' +' . $duration . ' minutes');
        $end = $endTs ? date('Y-m-d\TH:i:s', $endTs) : $start;
        $title = (string)($booking['service_name'] ?? 'Appointment');
        $customer = (string)($booking['customer_name'] ?? $booking['visitor_name'] ?? '');
        return [
            'title' => $title, 'start' => $start, 'end' => $end,
            'description' => 'BookMe booking ' . ($booking['id'] ?? '') . ($customer !== '' ? ' for ' . $customer : ''),
            'attendees' => array_values(array_filter([(string)($booking['customer_email'] ?? $booking['visitor_email'] ?? '')])),
        ];
    }

    public static function googleEventBody(array $payload): array
    {
        return ['summary' => $payload['title'], 'description' => $payload['description'],
            'start' => ['dateTime' => $payload['start']], 'end' => ['dateTime' => $payload['end']],
            'attendees' => array_map(fn($e) => ['email' => $e], $payload['attendees'])];
    }

    public static function msEventBody(array $payload): array
    {
        return ['subject' => $payload['title'], 'body' => ['contentType' => 'text', 'content' => $payload['description']],
            'start' => ['dateTime' => $payload['start'], 'timeZone' => 'UTC'], 'end' => ['dateTime' => $payload['end'], 'timeZone' => 'UTC'],
            'attendees' => array_map(fn($e) => ['emailAddress' => ['address' => $e], 'type' => 'required'], $payload['attendees'])];
    }

    public static function createCalendarEvent(string $provider, string $token, array $booking, ?callable $http = null): array
    {
        if (!in_array($provider, ['google', 'microsoft'], true)) return ['ok' => false, 'error' => 'Unknown provider'];
        if ($token === '') return ['ok' => false, 'error' => 'No OAuth token saved — connect ' . $provider . ' first'];
        $payload = self::calendarEventPayload($booking);
        $url = $provider === 'google' ? 'https://www.googleapis.com/calendar/v3/calendars/primary/events' : 'https://graph.microsoft.com/v1.0/me/events';
        $body = json_encode($provider === 'google' ? self::googleEventBody($payload) : self::msEventBody($payload));
        if ($http) return $http($url, $token, $body);
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'], CURLOPT_TIMEOUT => 20]);
        $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        $data = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
        if ($code >= 200 && $code < 300) return ['ok' => true, 'event_id' => $data['id'] ?? null];
        return ['ok' => false, 'http_status' => $code, 'error' => (string)($data['error']['message'] ?? 'Provider rejected the event — token may be expired, reconnect and try again')];
    }

    // ---------------- Backup SQL splitter (quote-aware) ----------------
    public static function splitSqlStatements(string $sql): array
    {
        $out = []; $cur = ''; $inSingle = false; $inDouble = false; $inBacktick = false; $inLineComment = false; $inBlockComment = false;
        $len = strlen($sql);
        for ($i = 0; $i < $len; $i++) {
            $c = $sql[$i]; $n = $sql[$i + 1] ?? '';
            if ($inLineComment) { if ($c === "\n") $inLineComment = false; continue; }
            if ($inBlockComment) { if ($c === '*' && $n === '/') { $inBlockComment = false; $i++; } continue; }
            if (!$inSingle && !$inDouble && !$inBacktick) {
                if ($c === '-' && $n === '-' && ($sql[$i + 2] ?? '') === ' ') { $inLineComment = true; $i++; continue; }
                if ($c === '#') { $inLineComment = true; continue; }
                if ($c === '/' && $n === '*') { $inBlockComment = true; $i++; continue; }
            }
            if ($c === "'" && !$inDouble && !$inBacktick) { if ($sql[$i - 1] ?? '' !== '\\') $inSingle = !$inSingle; }
            elseif ($c === '"' && !$inSingle && !$inBacktick) { if ($sql[$i - 1] ?? '' !== '\\') $inDouble = !$inDouble; }
            elseif ($c === '`' && !$inSingle && !$inDouble) { $inBacktick = !$inBacktick; }
            if ($c === ';' && !$inSingle && !$inDouble && !$inBacktick) { $stmt = trim($cur); if ($stmt !== '') $out[] = $stmt; $cur = ''; continue; }
            $cur .= $c;
        }
        $stmt = trim($cur); if ($stmt !== '') $out[] = $stmt;
        return $out;
    }

    public static function isRestoreStatementAllowed(string $stmt): bool
    {
        $up = strtoupper(ltrim($stmt));
        foreach (['CREATE TABLE', 'INSERT INTO', 'REPLACE INTO', 'CREATE TABLE IF NOT EXISTS'] as $prefix) {
            if (str_starts_with($up, $prefix)) return true;
        }
        return false;
    }

    // ---------------- Explicit webhook approval (amount-matched, idempotent) ----------------
    public static function applyVerifiedPayment(PDO $pdo, string $adminId, string $deliveryId): array
    {
        $s = $pdo->prepare("SELECT * FROM bm6_deliveries WHERE id=? AND admin_id=? AND status='received_verified'");
        $s->execute([$deliveryId, $adminId]); $row = $s->fetch();
        if (!$row) return ['ok' => false, 'error' => 'Verified payment event not found, or already applied'];
        $payload = json_decode((string)($row['payload_json'] ?? ''), true) ?: [];
        // Razorpay: payload.entity.order_id / amount (paise). Stripe: data.object.metadata.order_id / amount_total (cents).
        $entity = $payload['entity'] ?? $payload['data']['object'] ?? [];
        $orderId = (string)($entity['order_id'] ?? $payload['data']['object']['metadata']['order_id'] ?? $payload['data']['object']['client_reference_id'] ?? $payload['order_id'] ?? '');
        $amountRaw = $entity['amount'] ?? $entity['amount_total'] ?? $entity['amount_paid'] ?? null;
        if ($orderId === '' || $amountRaw === null) return ['ok' => false, 'error' => 'This webhook payload does not identify an order and amount — apply it manually from Payments'];
        $amount = (float)$amountRaw / 100.0; // both Razorpay (paise) and Stripe (cents) are minor units
        $s = $pdo->prepare("SELECT id, total, payment_status, currency FROM orders WHERE id=? AND admin_id=?");
        $s->execute([$orderId, $adminId]); $order = $s->fetch();
        if (!$order) return ['ok' => false, 'error' => 'Order not found for this business'];
        if (($order['payment_status'] ?? '') === 'paid') return ['ok' => false, 'error' => 'Order is already marked paid — nothing to apply'];
        if (abs((float)$order['total'] - $amount) > 0.01) return ['ok' => false, 'error' => 'Amount mismatch: webhook ' . number_format($amount, 2) . ' vs order ' . number_format((float)$order['total'], 2) . ' — not applied'];
        // Atomic claim: only the first approval wins; a second click finds no received_verified row.
        $claim = $pdo->prepare("UPDATE bm6_deliveries SET status='applied' WHERE id=? AND admin_id=? AND status='received_verified'");
        $claim->execute([$deliveryId, $adminId]);
        if ($claim->rowCount() === 0) return ['ok' => false, 'error' => 'Already applied'];
        $pdo->prepare("UPDATE orders SET payment_status='paid' WHERE id=? AND admin_id=?")->execute([$orderId, $adminId]);
        try {
            $pdo->prepare("INSERT INTO payments (id, admin_id, invoice_id, amount, method, currency, status, paid_at, created_at) VALUES (?,?,?,?,?,?, 'completed', NOW(), NOW())")
                ->execute([bin2hex(random_bytes(16)), $adminId, null, $amount, (string)($row['provider'] ?? 'webhook'), (string)($order['currency'] ?? 'INR')]);
        } catch (Throwable) { /* payments table shape varies by install; the order update above is the source of truth */ }
        if (function_exists('audit_log')) {
            try { audit_log($adminId, 'webhook_payment_applied', 'order', $orderId, ['delivery_id' => $deliveryId, 'amount' => $amount]); } catch (Throwable) {}
        }
        return ['ok' => true, 'order_id' => $orderId, 'amount' => $amount];
    }
}
