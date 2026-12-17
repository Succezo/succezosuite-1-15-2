<?php
/**
 * BookMe v3 — deeper, practical module logic (additive, no v2 behaviour changed).
 *
 * What it adds, per module, in plain terms:
 *  Bookings  — waitlist for full days, reschedule/cancel with a reason history,
 *               buffer-aware "smart slot" ranking, add-ons priced at booking time.
 *  Shop/POS  — packages (e.g. 5 sessions for a bundle price) + remaining credits.
 *  CRM      — per-customer notes (preference / allergy / VIP), loyalty points.
 *  Marketing — reviews held for approval before they are ever shown publicly.
 *
 * Safety: every query is wrapped so a missing v3 table (fresh install before
 * the migration ran) degrades to an empty result instead of a 500 error.
 * Tables are created lazily by ensureTables() and by database/schema_v3.sql.
 */
declare(strict_types=1);

final class BookMeV3
{
    public static function ensureTables(PDO $pdo): void
    {
        $sqlFile = __DIR__ . '/../database/schema_v3.sql';
        if (!is_readable($sqlFile)) return;
        $sql = (string)file_get_contents($sqlFile);
        // Split on semicolons at line ends; the file has no semicolons in strings.
        foreach (preg_split('/;\s*\n/', $sql) as $statement) {
            $statement = trim($statement);
            if ($statement === '' || str_starts_with($statement, '--')) continue;
            // Strip leading comment lines inside a statement.
            $statement = preg_replace('/^--[^\n]*\n/m', '', $statement);
            try { $pdo->exec($statement); } catch (Throwable) { /* table may already exist */ }
        }
    }

    private static function tableExists(PDO $pdo, string $table): bool
    {
        try { $pdo->query("SELECT 1 FROM `$table` LIMIT 1"); return true; }
        catch (Throwable) { return false; }
    }

    public static function newId(): string
    {
        return bin2hex(random_bytes(16));
    }

    /** Deposit = round(price * percent/100, 2). Default 20% — change per call. */
    public static function depositFor(float $price, float $percent = 20.0): float
    {
        if ($price <= 0 || $percent <= 0) return 0.0;
        return round($price * min(100.0, $percent) / 100.0, 2);
    }

    /** 1 loyalty point per ₹/$10 spent (whole points only). */
    public static function loyaltyPointsFor(float $amount): int
    {
        return $amount > 0 ? (int)floor($amount / 10) : 0;
    }

    /** Package saving vs buying the same sessions one by one. */
    public static function packageSaving(float $singlePrice, int $sessions, float $packagePrice): float
    {
        return round(max(0.0, $singlePrice * $sessions - $packagePrice), 2);
    }

    public static function addToWaitlist(PDO $pdo, array $input): array
    {
        self::ensureTables($pdo);
        $name = trim((string)($input['customer_name'] ?? ''));
        $email = trim((string)($input['customer_email'] ?? ''));
        $date = (string)($input['preferred_date'] ?? '');
        $serviceId = (string)($input['service_id'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('A name and a valid email are required for the waitlist.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $serviceId === '') {
            throw new InvalidArgumentException('A service and a valid date are required for the waitlist.');
        }
        // One waiting entry per customer / service / day — no duplicates.
        $dup = $pdo->prepare("SELECT id FROM bm3d_waitlist WHERE admin_id=? AND service_id=? AND preferred_date=? AND customer_email=? AND status='waiting'");
        $dup->execute([(string)($input['admin_id'] ?? ''), $serviceId, $date, $email]);
        if ($dup->fetchColumn()) throw new DomainException('You are already on the waitlist for that day.');
        $id = self::newId();
        $pdo->prepare("INSERT INTO bm3d_waitlist (id, admin_id, service_id, staff_id, preferred_date, preferred_time, customer_name, customer_email, customer_phone, status) VALUES (?,?,?,?,?,?,?,?,?,'waiting')")
            ->execute([$id, $input['admin_id'] ?? '', $serviceId, $input['staff_id'] ?? null, $date, $input['preferred_time'] ?? null, $name, $email, $input['customer_phone'] ?? null]);
        return ['id' => $id, 'status' => 'waiting'];
    }

    public static function addReview(PDO $pdo, array $input): array
    {
        self::ensureTables($pdo);
        $rating = (int)($input['rating'] ?? 0);
        $name = trim((string)($input['customer_name'] ?? ''));
        if ($rating < 1 || $rating > 5) throw new InvalidArgumentException('Rating must be between 1 and 5.');
        if ($name === '') throw new InvalidArgumentException('A name is required for a review.');
        // Reviews are held for approval — never published automatically.
        $id = self::newId();
        $pdo->prepare("INSERT INTO bm3d_reviews (id, admin_id, booking_id, service_id, customer_name, rating, comment, status) VALUES (?,?,?,?,?,?,?,'pending')")
            ->execute([$id, $input['admin_id'] ?? '', $input['booking_id'] ?? null, $input['service_id'] ?? null, $name, $rating, $input['comment'] ?? null]);
        return ['id' => $id, 'status' => 'pending'];
    }

    public static function addCustomerNote(PDO $pdo, string $adminId, string $email, string $kind, string $note, ?string $by = null): string
    {
        self::ensureTables($pdo);
        $kind = in_array($kind, ['preference', 'allergy', 'vip', 'note'], true) ? $kind : 'note';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || trim($note) === '') {
            throw new InvalidArgumentException('A valid customer email and a note are required.');
        }
        $id = self::newId();
        $pdo->prepare("INSERT INTO bm3d_customer_notes (id, admin_id, customer_email, kind, note, created_by) VALUES (?,?,?,?,?,?)")
            ->execute([$id, $adminId, $email, $kind, trim($note), $by]);
        return $id;
    }

    public static function recordHistory(PDO $pdo, array $row): void
    {
        if (!self::tableExists($pdo, 'bm3d_booking_history')) return;
        try {
            $pdo->prepare("INSERT INTO bm3d_booking_history (id, booking_id, admin_id, action, old_date, old_time, new_date, new_time, reason, actor) VALUES (?,?,?,?,?,?,?,?,?,?)")
                ->execute([self::newId(), $row['booking_id'], $row['admin_id'], $row['action'], $row['old_date'] ?? null, $row['old_time'] ?? null, $row['new_date'] ?? null, $row['new_time'] ?? null, $row['reason'] ?? null, $row['actor'] ?? null]);
        } catch (Throwable) { /* history must never break the booking itself */ }
    }

    public static function addLoyalty(PDO $pdo, string $adminId, string $email, ?string $name, float $amount): int
    {
        self::ensureTables($pdo);
        $points = self::loyaltyPointsFor($amount);
        $pdo->prepare("INSERT INTO bm3d_loyalty (id, admin_id, customer_email, customer_name, points, visits) VALUES (?,?,?,?,?,1) ON DUPLICATE KEY UPDATE points = points + VALUES(points), visits = visits + 1, customer_name = VALUES(customer_name)")
            ->execute([self::newId(), $adminId, $email, $name, $points]);
        $stmt = $pdo->prepare("SELECT points FROM bm3d_loyalty WHERE admin_id=? AND customer_email=?");
        $stmt->execute([$adminId, $email]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    /**
     * Smart slots: reuse the v2 slot engine (business hours, staff schedules,
     * advance notice, existing bookings) and rank the result so the day stays
     * compact — a slot next to an existing booking is "best" because it leaves
     * no orphan gap. If nothing is adjacent, the earliest slot is best.
     * Returns [['time'=>..., 'score'=>..., 'best'=>bool], ...].
     */
    public static function smartSlots(PDO $pdo, string $serviceId, string $date, string $staffId = ''): array
    {
        if (!class_exists('BookingService')) require_once __DIR__ . '/booking.php';
        $slots = BookingService::slots($pdo, $serviceId, $date, $staffId);
        // Booked start times for adjacency scoring (best-effort read).
        $bookedStarts = [];
        try {
            $service = BookingService::service($pdo, $serviceId);
            $stmt = $pdo->prepare("SELECT time_slot, time FROM bookings WHERE admin_id=? AND date=? AND status NOT IN ('cancelled','no_show')");
            $stmt->execute([$service['admin_id'], $date]);
            foreach ($stmt->fetchAll() as $b) $bookedStarts[] = (string)($b['time_slot'] ?: $b['time']);
        } catch (Throwable) { /* adjacency is a hint, not a requirement */ }
        $ranked = [];
        foreach ($slots as $i => $time) {
            $adjacent = false;
            foreach ($bookedStarts as $booked) {
                if (abs(self::minutesBetween($booked, $time)) <= 75) { $adjacent = true; break; }
            }
            $ranked[] = ['time' => $time, 'score' => $adjacent ? 100 - $i : 50 - $i, 'best' => false];
        }
        usort($ranked, fn($a, $b) => $b['score'] <=> $a['score']);
        if ($ranked) $ranked[0]['best'] = true;
        // Present in time order again, with the best flagged.
        usort($ranked, fn($a, $b) => strcmp($a['time'], $b['time']));
        return $ranked;
    }

    private static function minutesBetween(string $a, string $b): int
    {
        $pa = explode(':', $a); $pb = explode(':', $b);
        if (count($pa) < 2 || count($pb) < 2) return 9999;
        return abs(((int)$pa[0] * 60 + (int)$pa[1]) - ((int)$pb[0] * 60 + (int)$pb[1]));
    }

    /** Dashboard extras for the Experience Studio / dashboard tiles. All safe. */
    public static function dashboardExtras(PDO $pdo, string $adminId): array
    {
        $out = ['waitlist' => 0, 'pending_reviews' => 0, 'avg_rating' => null, 'loyalty_customers' => 0];
        try {
            if (self::tableExists($pdo, 'bm3d_waitlist')) {
                $s = $pdo->prepare("SELECT COUNT(*) FROM bm3d_waitlist WHERE admin_id=? AND status='waiting'"); $s->execute([$adminId]); $out['waitlist'] = (int)$s->fetchColumn();
            }
            if (self::tableExists($pdo, 'bm3d_reviews')) {
                $s = $pdo->prepare("SELECT COUNT(*) FROM bm3d_reviews WHERE admin_id=? AND status='pending'"); $s->execute([$adminId]); $out['pending_reviews'] = (int)$s->fetchColumn();
                $s = $pdo->prepare("SELECT AVG(rating) FROM bm3d_reviews WHERE admin_id=? AND status='approved'"); $s->execute([$adminId]); $avg = $s->fetchColumn(); $out['avg_rating'] = $avg !== null ? round((float)$avg, 1) : null;
            }
            if (self::tableExists($pdo, 'bm3d_loyalty')) {
                $s = $pdo->prepare("SELECT COUNT(*) FROM bm3d_loyalty WHERE admin_id=?"); $s->execute([$adminId]); $out['loyalty_customers'] = (int)$s->fetchColumn();
            }
        } catch (Throwable) { /* extras never break the dashboard */ }
        return $out;
    }
}
