<?php
/**
 * BookMe v4 — deeper depth for EVERY module, on top of v2 + v3.
 *
 * Deliberately NOT re-implementing what v2 already has well: coupons,
 * purchases, inventory_movements, dark theme, WhatsApp API plumbing.
 * v4 fills the gaps found by auditing v2/v3 (see docs/history/UPGRADE_V4.md).
 *
 * Pure functions (no DB) are unit-testable and are tested in /tmp tests:
 * recurring dates, cancellation policy, group capacity, SEO score, chat
 * routing, WhatsApp template validation, meeting join window, timezone
 * conversion, RFM segmentation, lead scoring, instalments, stock forecast,
 * form conditional logic, spam score, UTM building, webhook signing, ICS.
 *
 * DB functions degrade gracefully: a missing v4 table returns an empty
 * result instead of a 500, exactly like v3.
 */
declare(strict_types=1);

final class BookMeV4
{
    public static function ensureTables(PDO $pdo): void
    {
        $file = __DIR__ . '/../database/schema_v4.sql';
        if (!is_readable($file)) return;
        foreach (preg_split('/;\s*\n/', (string)file_get_contents($file)) as $stmt) {
            $stmt = trim(preg_replace('/^--[^\n]*\n/m', '', (string)$stmt));
            if ($stmt === '') continue;
            try { $pdo->exec($stmt); } catch (Throwable) { /* already exists */ }
        }
    }

    private static function tableExists(PDO $pdo, string $table): bool
    {
        try { $pdo->query("SELECT 1 FROM `$table` LIMIT 1"); return true; }
        catch (Throwable) { return false; }
    }

    public static function newId(): string { return bin2hex(random_bytes(16)); }

    // ============================ BOOKINGS ============================
    /** Recurring dates: daily / weekly (same weekday) / monthly (same day). */
    public static function recurringDates(string $start, string $frequency, int $count): array
    {
        if (!in_array($frequency, ['daily', 'weekly', 'monthly'], true)) throw new InvalidArgumentException('Frequency must be daily, weekly or monthly.');
        if ($count < 1 || $count > 52) throw new InvalidArgumentException('Occurrences must be 1–52.');
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $start);
        if (!$d || $d->format('Y-m-d') !== $start) throw new InvalidArgumentException('Invalid start date.');
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $out[] = $d->format('Y-m-d');
            $d = $frequency === 'daily' ? $d->modify('+1 day') : ($frequency === 'weekly' ? $d->modify('+7 days') : $d->modify('+1 month'));
        }
        return $out;
    }

    /** Group capacity: seats left = max - already booked (never below 0). */
    public static function seatsRemaining(int $maxAttendees, int $booked): int
    {
        return max(0, $maxAttendees - max(0, $booked));
    }

    /** Hours between now and the appointment, negative if in the past. */
    public static function hoursUntil(string $date, string $time, ?string $now = null): float
    {
        $appt = new DateTimeImmutable("$date $time");
        $ref = $now ? new DateTimeImmutable($now) : new DateTimeImmutable();
        return ($appt->getTimestamp() - $ref->getTimestamp()) / 3600;
    }

    /**
     * Cancellation policy: free if cancelled >= $freeHours before the slot,
     * otherwise $feePercent of the price. Returns [can_cancel_free, fee].
     */
    public static function cancellationFee(float $price, string $date, string $time, int $freeHours = 24, float $feePercent = 50.0, ?string $now = null): array
    {
        $free = self::hoursUntil($date, $time, $now) >= $freeHours;
        return ['free' => $free, 'fee' => $free ? 0.0 : round($price * $feePercent / 100, 2)];
    }

    /** 6-character check-in code (no confusing 0/O/1/I). */
    public static function checkinCode(): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';
        for ($i = 0; $i < 6; $i++) $code .= $chars[random_int(0, strlen($chars) - 1)];
        return $code;
    }

    public static function checkIn(PDO $pdo, string $adminId, string $bookingId): array
    {
        self::ensureTables($pdo);
        if (!self::tableExists($pdo, 'bm4_checkins')) return ['code' => self::checkinCode(), 'stored' => false];
        $existing = $pdo->prepare("SELECT code FROM bm4_checkins WHERE booking_id=?");
        $existing->execute([$bookingId]);
        if ($row = $existing->fetch()) return ['code' => $row['code'], 'stored' => true, 'already' => true];
        $code = self::checkinCode();
        $pdo->prepare("INSERT INTO bm4_checkins (id, booking_id, admin_id, code) VALUES (?,?,?,?)")->execute([self::newId(), $bookingId, $adminId, $code]);
        return ['code' => $code, 'stored' => true];
    }

    // ============================ LANDING PAGES ============================
    /** SEO score 0–100: title 30–60 chars, description 120–160, >=1 heading block, >=1 image block, >=1 CTA. */
    public static function seoScore(string $title, string $description, array $blocks): array
    {
        $score = 0; $issues = [];
        $tl = strlen($title); $dl = strlen($description);
        if ($tl >= 30 && $tl <= 60) $score += 25; else $issues[] = 'Title should be 30–60 characters (now ' . $tl . ').';
        if ($dl >= 120 && $dl <= 160) $score += 25; else $issues[] = 'Description should be 120–160 characters (now ' . $dl . ').';
        $types = array_column($blocks, 'type');
        if (in_array('heading', $types, true) || in_array('hero', $types, true)) $score += 20; else $issues[] = 'Add a heading or hero block.';
        if (in_array('image', $types, true) || in_array('gallery', $types, true)) $score += 15; else $issues[] = 'Add an image or gallery block.';
        if (in_array('cta', $types, true) || in_array('button', $types, true) || in_array('booking_form', $types, true)) $score += 15; else $issues[] = 'Add a call-to-action or booking form.';
        return ['score' => $score, 'issues' => $issues];
    }

    /** A/B pick: weighted choice, deterministic per visitor (same visitor always sees the same variant). */
    public static function pickVariant(array $variants, string $visitorKey): ?array
    {
        $active = array_values(array_filter($variants, fn($v) => !empty($v['is_active'])));
        if (!$active) return null;
        $total = array_sum(array_column($active, 'weight'));
        if ($total <= 0) return $active[0];
        $hash = hexdec(substr(md5($visitorKey), 0, 8)) % $total;
        $running = 0;
        foreach ($active as $v) { $running += (int)$v['weight']; if ($hash < $running) return $v; }
        return $active[count($active) - 1];
    }

    public static function snapshotPageVersion(PDO $pdo, string $adminId, string $pageId, array $blocks, ?string $note = null): string
    {
        self::ensureTables($pdo);
        $id = self::newId();
        if (self::tableExists($pdo, 'bm4_page_versions')) {
            $pdo->prepare("INSERT INTO bm4_page_versions (id, page_id, admin_id, blocks, note) VALUES (?,?,?,?,?)")->execute([$id, $pageId, $adminId, json_encode($blocks), $note]);
        }
        return $id;
    }

    // ============================ CHAT & WHATSAPP ============================
    /** Keyword routing — transparent rules, not a fake "AI". */
    public static function routeChat(string $message): string
    {
        $m = strtolower($message);
        if (preg_match('/\b(refund|payment|paid|invoice|charge|price|cost)\b/', $m)) return 'billing';
        if (preg_match('/\b(book|appointment|reschedule|cancel|slot|available)\b/', $m)) return 'bookings';
        if (preg_match('/\b(coupon|discount|offer|deal)\b/', $m)) return 'sales';
        return 'support';
    }

    /** WhatsApp template validation: placeholders must be {{1}}, {{2}}… in order, no gaps. */
    public static function validateWaTemplate(string $body): array
    {
        preg_match_all('/\{\{(\d+)\}\}/', $body, $matches);
        $nums = array_map('intval', $matches[1]);
        $issues = [];
        if (trim($body) === '') $issues[] = 'Template body is empty.';
        if (strlen($body) > 1024) $issues[] = 'WhatsApp templates should stay under 1024 characters.';
        foreach ($nums as $i => $n) if ($n !== $i + 1) { $issues[] = 'Placeholders must run {{1}}, {{2}}… in order.'; break; }
        return ['valid' => $issues === [], 'issues' => $issues, 'placeholders' => count($nums)];
    }

    public static function renderWaTemplate(string $body, array $values): string
    {
        foreach ($values as $i => $v) $body = str_replace('{{' . ($i + 1) . '}}', (string)$v, $body);
        return $body;
    }

    public static function queueWa(PDO $pdo, string $adminId, string $phone, string $template, string $body): string
    {
        self::ensureTables($pdo);
        $id = self::newId();
        if (self::tableExists($pdo, 'bm4_wa_queue')) {
            $pdo->prepare("INSERT INTO bm4_wa_queue (id, admin_id, phone, template_name, body) VALUES (?,?,?,?,?)")->execute([$id, $adminId, $phone, $template, $body]);
        }
        return $id;
    }

    // ============================ MEETINGS ============================
    /** Join window: 15 min before start until 15 min after the scheduled end. */
    public static function canJoinMeeting(string $date, string $startTime, int $durationMin, ?string $now = null): bool
    {
        $start = new DateTimeImmutable("$date $startTime");
        $ref = $now ? new DateTimeImmutable($now) : new DateTimeImmutable();
        return $ref >= $start->modify('-15 minutes') && $ref <= $start->modify("+$durationMin minutes")->modify('+15 minutes');
    }

    public static function convertTime(string $datetime, string $fromTz, string $toTz): string
    {
        $d = new DateTimeImmutable($datetime, new DateTimeZone($fromTz));
        return $d->setTimezone(new DateTimeZone($toTz))->format('Y-m-d H:i');
    }

    // ============================ SHOP / POS ============================
    /** Bundle price: sum of items minus a bundle discount percent. */
    public static function bundlePrice(array $prices, float $discountPercent): float
    {
        return round(array_sum($prices) * (1 - min(100, max(0, $discountPercent)) / 100), 2);
    }

    /** Variant price: base + selected option deltas. */
    public static function variantPrice(float $base, array $deltas): float
    {
        return round($base + array_sum($deltas), 2);
    }

    /** Split a POS total across payment methods; must sum exactly (to the cent). */
    public static function splitPayment(float $total, array $parts): array
    {
        $sum = round(array_sum($parts), 2);
        if (abs($sum - round($total, 2)) > 0.009) throw new InvalidArgumentException('Split payments must add up to the total.');
        return array_map(fn($v) => round((float)$v, 2), $parts);
    }

    /** Loyalty redemption: 100 points = 1 unit of currency by default. */
    public static function loyaltyValue(int $points, int $pointsPerUnit = 100): float
    {
        return round(max(0, $points) / $pointsPerUnit, 2);
    }

    public static function createGiftCard(PDO $pdo, string $adminId, float $amount, ?string $expires = null): array
    {
        self::ensureTables($pdo);
        $code = 'BM-' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 10));
        $id = self::newId();
        if (self::tableExists($pdo, 'bm4_gift_cards')) {
            $pdo->prepare("INSERT INTO bm4_gift_cards (id, admin_id, code, initial_amount, balance, expires_at) VALUES (?,?,?,?,?,?)")->execute([$id, $adminId, $code, $amount, $amount, $expires]);
        }
        return ['id' => $id, 'code' => $code, 'balance' => round($amount, 2)];
    }

    public static function redeemGiftCard(PDO $pdo, string $adminId, string $code, float $amount): array
    {
        self::ensureTables($pdo);
        if (!self::tableExists($pdo, 'bm4_gift_cards')) throw new DomainException('Gift cards are not available yet.');
        $s = $pdo->prepare("SELECT * FROM bm4_gift_cards WHERE admin_id=? AND code=? AND status='active'");
        $s->execute([$adminId, $code]);
        $card = $s->fetch();
        if (!$card) throw new DomainException('Gift card not found or already used.');
        if ($card['expires_at'] && $card['expires_at'] < date('Y-m-d')) throw new DomainException('Gift card has expired.');
        $use = min((float)$card['balance'], $amount);
        $left = round((float)$card['balance'] - $use, 2);
        $pdo->prepare("UPDATE bm4_gift_cards SET balance=?, status=? WHERE id=?")->execute([$left, $left <= 0 ? 'used' : 'active', $card['id']]);
        return ['used' => $use, 'remaining' => $left, 'shortfall' => round($amount - $use, 2)];
    }

    public static function holdCart(PDO $pdo, string $adminId, array $items, float $total, ?string $note = null): string
    {
        self::ensureTables($pdo);
        $id = self::newId();
        if (self::tableExists($pdo, 'bm4_held_carts')) {
            $pdo->prepare("INSERT INTO bm4_held_carts (id, admin_id, items, total, note) VALUES (?,?,?,?,?)")->execute([$id, $adminId, json_encode($items), $total, $note]);
        }
        return $id;
    }

    // ============================ CRM & FINANCE ============================
    /**
     * RFM segmentation from real counts: recency in days, frequency = visits,
     * monetary = total spent. Thresholds are documented, not hidden magic.
     */
    public static function rfmSegment(int $recencyDays, int $frequency, float $monetary): string
    {
        if ($recencyDays > 180) return 'Lost';
        if ($frequency >= 5 && $monetary >= 5000) return 'Champion';
        if ($frequency >= 3) return 'Loyal';
        if ($recencyDays <= 30 && $frequency <= 1) return 'New';
        if ($recencyDays > 90) return 'At risk';
        return 'Regular';
    }

    /** Lead score 0–100: source + interactions + stated budget, capped. */
    public static function leadScore(string $source, int $interactions, float $budget): int
    {
        $sourcePoints = ['referral' => 30, 'website' => 20, 'whatsapp' => 20, 'walk_in' => 15, 'ads' => 10];
        $score = ($sourcePoints[strtolower($source)] ?? 5) + min(40, $interactions * 10) + ($budget >= 5000 ? 30 : ($budget >= 1000 ? 15 : 0));
        return min(100, $score);
    }

    /** Equal instalments that sum exactly: rounding goes to the last one. */
    public static function instalments(float $total, int $count, string $firstDue): array
    {
        if ($count < 2 || $count > 12) throw new InvalidArgumentException('Instalments must be 2–12.');
        $base = floor($total * 100 / $count) / 100;
        $out = []; $date = new DateTimeImmutable($firstDue);
        for ($i = 1; $i <= $count; $i++) {
            $amount = $i === $count ? round($total - $base * ($count - 1), 2) : $base;
            $out[] = ['number' => $i, 'amount' => $amount, 'due_date' => $date->format('Y-m-d')];
            $date = $date->modify('+1 month');
        }
        return $out;
    }

    /** Overdue aging buckets for an invoice due date. */
    public static function agingBucket(string $dueDate, ?string $asOf = null): string
    {
        $due = new DateTimeImmutable($dueDate);
        $ref = $asOf ? new DateTimeImmutable($asOf) : new DateTimeImmutable();
        $days = (int)$ref->diff($due)->format('%r%a');
        if ($days >= 0) return 'Current';
        $overdue = abs($days);
        if ($overdue <= 30) return '1–30 days overdue';
        if ($overdue <= 60) return '31–60 days overdue';
        return '60+ days overdue';
    }

    /** Dunning stage by overdue days: 0 = current, 1 = gentle reminder, 2 = firm, 3 = final. */
    public static function dunningStage(string $dueDate, ?string $asOf = null): int
    {
        $due = new DateTimeImmutable($dueDate);
        $ref = $asOf ? new DateTimeImmutable($asOf) : new DateTimeImmutable();
        $overdue = max(0, (int)$ref->diff($due)->format('%r%a') * -1);
        if ($overdue === 0) return 0;
        if ($overdue <= 7) return 1;
        if ($overdue <= 30) return 2;
        return 3;
    }

    /** Referral code: readable, no ambiguous characters. */
    public static function referralCode(string $email): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Z0-9]/i', '', substr($email, 0, 4)) ?: 'BOOK');
        return $prefix . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    }

    // ============================ TEAM & HR ============================
    /** True if two shifts on the same day overlap (end == start is fine). */
    public static function shiftsOverlap(string $aStart, string $aEnd, string $bStart, string $bEnd): bool
    {
        return $aStart < $bEnd && $bStart < $aEnd;
    }

    /** Overtime: hours over 8 in a day, and weekly hours over 40 (pass the week's total). */
    public static function overtime(float $dayHours, float $weekHours): array
    {
        return ['daily_overtime' => max(0.0, $dayHours - 8), 'weekly_overtime' => max(0.0, $weekHours - 40)];
    }

    /** Leave days inclusive of both endpoints. */
    public static function leaveDays(string $start, string $end): int
    {
        $a = new DateTimeImmutable($start); $b = new DateTimeImmutable($end);
        if ($b < $a) throw new InvalidArgumentException('Leave end date is before the start date.');
        return (int)$a->diff($b)->format('%a') + 1;
    }

    // ============================ MARKETING ============================
    public static function utmUrl(string $base, string $source, string $medium, string $campaign): string
    {
        $sep = str_contains($base, '?') ? '&' : '?';
        return $base . $sep . http_build_query(['utm_source' => $source, 'utm_medium' => $medium, 'utm_campaign' => $campaign]);
    }

    /** Funnel conversion rates, each step as a % of the previous step. */
    public static function funnelRates(int $visits, int $leads, int $bookings, int $completed): array
    {
        $rate = fn($a, $b) => $b > 0 ? round($a / $b * 100, 1) : 0.0;
        return ['visit_to_lead' => $rate($leads, $visits), 'lead_to_booking' => $rate($bookings, $leads), 'booking_to_completed' => $rate($completed, $bookings), 'overall' => $rate($completed, $visits)];
    }

    // ============================ FORMS ============================
    /** Conditional logic: show a field only if every condition matches the answers. */
    public static function fieldVisible(array $conditions, array $answers): bool
    {
        foreach ($conditions as $c) {
            $actual = $answers[$c['field']] ?? null;
            $expected = $c['value'] ?? null;
            $op = $c['operator'] ?? 'equals';
            $match = $op === 'equals' ? $actual == $expected : ($op === 'not_equals' ? $actual != $expected : ($op === 'contains' ? str_contains((string)$actual, (string)$expected) : false));
            if (!$match) return false;
        }
        return true;
    }

    /** Spam score 0–100: honeypot filled, submitted in under 3s, or many links. */
    public static function spamScore(bool $honeypotFilled, int $secondsToSubmit, string $message): int
    {
        $score = 0;
        if ($honeypotFilled) $score += 60;
        if ($secondsToSubmit < 3) $score += 25;
        $links = substr_count(strtolower($message), 'http');
        if ($links >= 3) $score += 25; elseif ($links >= 1) $score += 5;
        return min(100, $score);
    }

    // ============================ INVENTORY ============================
    /** Days of stock left at current daily usage; null when usage is 0. */
    public static function stockDaysLeft(int $stock, float $avgDailyUsage): ?float
    {
        if ($avgDailyUsage <= 0) return null;
        return round($stock / $avgDailyUsage, 1);
    }

    /** FEFO pick: earliest-expiring batch first (null expiry = last). */
    public static function fefoOrder(array $batches): array
    {
        usort($batches, function ($a, $b) {
            $ea = $a['expires_at'] ?? '9999-12-31'; $eb = $b['expires_at'] ?? '9999-12-31';
            return strcmp($ea, $eb);
        });
        return $batches;
    }

    // ============================ INTEGRATIONS ============================
    /** HMAC-SHA256 webhook signature, in the format receivers verify against. */
    public static function webhookSignature(string $secret, string $payload): string
    {
        return 'sha256=' . hash_hmac('sha256', $payload, $secret);
    }

    /** Next retry in a backoff ladder: 1m, 5m, 30m, then stop after 3 attempts. */
    public static function webhookNextRetry(int $attempts): ?int
    {
        $ladder = [60, 300, 1800];
        return $ladder[$attempts] ?? null;
    }

    // ============================ REPORTS & SMART ACTIONS ============================
    /** Moving average over a series (window 3 by default), rounded to 2dp. */
    public static function movingAverage(array $values, int $window = 3): array
    {
        $out = [];
        foreach ($values as $i => $v) {
            $start = max(0, $i - $window + 1);
            $slice = array_slice($values, $start, $i - $start + 1); // trailing window only — never a future value
            $out[] = round(array_sum($slice) / count($slice), 2);
        }
        return $out;
    }

    public static function growthPercent(float $current, float $previous): ?float
    {
        if ($previous == 0.0) return null;
        return round(($current - $previous) / $previous * 100, 1);
    }

    /**
     * Next best actions — rule-based, labelled, from counts the dashboard
     * already has. No fake AI: each action says why it was suggested.
     */
    public static function nextBestActions(array $stats): array
    {
        $actions = [];
        if (($stats['pending_bookings'] ?? 0) > 0) $actions[] = ['priority' => 'high', 'title' => 'Confirm pending bookings', 'why' => ($stats['pending_bookings']) . ' booking(s) are waiting for confirmation.', 'link' => '/admin.php?view=bookings'];
        if (($stats['waitlist'] ?? 0) > 0) $actions[] = ['priority' => 'high', 'title' => 'Open a slot for the waitlist', 'why' => ($stats['waitlist']) . ' customer(s) are waiting for a full day.', 'link' => '/admin.php?view=experience'];
        if (($stats['low_stock'] ?? 0) > 0) $actions[] = ['priority' => 'medium', 'title' => 'Reorder low-stock items', 'why' => ($stats['low_stock']) . ' product(s) at or below reorder level.', 'link' => '/admin.php?view=inventory'];
        if (($stats['pending_reviews'] ?? 0) > 0) $actions[] = ['priority' => 'medium', 'title' => 'Approve pending reviews', 'why' => ($stats['pending_reviews']) . ' review(s) are held for approval.', 'link' => '/admin.php?view=experience'];
        if (($stats['overdue_invoices'] ?? 0) > 0) $actions[] = ['priority' => 'medium', 'title' => 'Follow up overdue invoices', 'why' => ($stats['overdue_invoices']) . ' invoice(s) are past due.', 'link' => '/admin.php?view=billing'];
        if (!$actions) $actions[] = ['priority' => 'low', 'title' => 'All caught up', 'why' => 'No pending bookings, waitlist, low stock or overdue invoices were found.', 'link' => '/admin.php'];
        return $actions;
    }

    // ============================ MODERN: ICS, NOTIFICATIONS, AUDIT ============================
    /** Minimal, standards-compliant .ics event text for a booking. */
    public static function icsForBooking(array $booking): string
    {
        $esc = fn($s) => str_replace([',', ';', "\n"], ['\\,', '\\;', '\\n'], (string)$s);
        $start = (new DateTimeImmutable($booking['date'] . ' ' . ($booking['time'] ?? '09:00')))->format('Ymd\\THis');
        $duration = (int)($booking['duration'] ?? 60);
        $end = (new DateTimeImmutable($booking['date'] . ' ' . ($booking['time'] ?? '09:00')))->modify("+$duration minutes")->format('Ymd\\THis');
        return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//BookMe//Booking//EN\r\nBEGIN:VEVENT\r\nUID:" . $esc($booking['id']) . "@bookme\r\nDTSTAMP:" . gmdate('Ymd\\THis\\Z') . "\r\nDTSTART:$start\r\nDTEND:$end\r\nSUMMARY:" . $esc($booking['service_name'] ?? 'Appointment') . "\r\nDESCRIPTION:" . $esc($booking['notes'] ?? '') . "\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
    }

    public static function notify(PDO $pdo, string $adminId, string $kind, string $title, ?string $body = null, ?string $link = null): string
    {
        self::ensureTables($pdo);
        $id = self::newId();
        if (self::tableExists($pdo, 'bm4_notifications')) {
            $pdo->prepare("INSERT INTO bm4_notifications (id, admin_id, kind, title, body, link) VALUES (?,?,?,?,?,?)")->execute([$id, $adminId, $kind, $title, $body, $link]);
        }
        return $id;
    }

    public static function audit(PDO $pdo, string $adminId, ?string $actor, string $action, ?string $entity, ?string $entityId, $before = null, $after = null): void
    {
        if (!self::tableExists($pdo, 'bm4_audit')) return;
        try {
            $pdo->prepare("INSERT INTO bm4_audit (id, admin_id, actor, action, entity, entity_id, before_json, after_json) VALUES (?,?,?,?,?,?,?,?)")
                ->execute([self::newId(), $adminId, $actor, $action, $entity, $entityId, $before !== null ? json_encode($before) : null, $after !== null ? json_encode($after) : null]);
        } catch (Throwable) { /* audit must never break the action itself */ }
    }

    /** CSV row escaping (quotes, commas, newlines) — for report exports. */
    public static function csvRow(array $row): string
    {
        $cells = array_map(function ($v) {
            $s = (string)$v;
            return str_contains($s, ',') || str_contains($s, '"') || str_contains($s, "\n") ? '"' . str_replace('"', '""', $s) . '"' : $s;
        }, $row);
        return implode(',', $cells);
    }
}
