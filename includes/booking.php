<?php
declare(strict_types=1);

final class BookingService
{
    /** Booking state machine. Terminal states have no outgoing transitions:
     * a completed booking is history, and a cancelled/no-show booking is
     * corrected by creating a new booking, not by resurrecting the old one.
     * (V1.9 treated cancelled -> confirmed as a correction; V1.10 closes it
     * because it silently revived bookings customers were told were cancelled.) */
    public static function allowedTransitions(): array
    {
        return [
            'pending' => ['confirmed', 'completed', 'cancelled', 'no_show'],
            'confirmed' => ['completed', 'cancelled', 'no_show'],
            'completed' => [],
            'cancelled' => [],
            'no_show' => [],
        ];
    }

    public static function assertTransition(string $from, string $to): void
    {
        $allowed = self::allowedTransitions()[$from] ?? null;
        if ($allowed === null) throw new DomainException('Unknown booking status: ' . $from);
        if (!in_array($to, $allowed, true)) throw new DomainException("Booking cannot move from $from to $to");
    }

    public static function assertNotTerminal(string $status, string $action): void
    {
        if (in_array($status, ['completed', 'cancelled', 'no_show'], true)) throw new DomainException("A $status booking cannot be $action");
    }

    public static function reschedule(PDO $pdo, array $booking, string $date, string $time): void
    {
        self::assertNotTerminal((string)($booking['status'] ?? ''), 'rescheduled');
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT id FROM admins WHERE id = ? FOR UPDATE');
            $lock->execute([$booking['admin_id']]);
            $pdo->prepare("UPDATE bookings SET status = 'cancelled' WHERE id = ?")->execute([$booking['id']]);
            $slots = self::slots($pdo, $booking['service_id'], $date, $booking['staff_id'] ?? '');
            if (!in_array($time, $slots, true)) throw new DomainException('This time slot is no longer available');
            $pdo->prepare('UPDATE bookings SET date = ?, time = ?, time_slot = ?, status = ? WHERE id = ?')->execute([$date, $time, $time, $booking['status'], $booking['id']]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
    }
    public static function service(PDO $pdo, string $id): array
    {
        $stmt = $pdo->prepare('SELECT * FROM services WHERE id = ? AND is_active = 1 AND deleted_at IS NULL'); // V1.4: 'active' is a legacy duplicate flag, updated by some code paths and not others — is_active is the standard.
        $stmt->execute([$id]);
        $service = $stmt->fetch();
        if (!$service || empty($service['admin_id'])) throw new InvalidArgumentException('Service not found');
        return $service;
    }

    public static function slots(PDO $pdo, string $serviceId, string $date, string $staffId = ''): array
    {
        $service = self::service($pdo, $serviceId);
        $settings = get_admin_settings($service['admin_id']);
        $zone = new DateTimeZone($settings['timezone'] ?? APP_TIMEZONE);
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $zone);
        if (!$day || $day->format('Y-m-d') !== $date) throw new InvalidArgumentException('Invalid date');
        $now = new DateTimeImmutable('now', $zone);
        if ($day < $now->setTime(0, 0) || $day > $now->modify('+' . max(1, (int)($settings['maxBookingDays'] ?? 90)) . ' days')) return [];
        [$start, $end] = array_pad(explode('-', $settings['business_hours'] ?? '09:00-17:00'), 2, '17:00');
        if (!preg_match('/^\d{2}:\d{2}$/', trim($start)) || !preg_match('/^\d{2}:\d{2}$/', trim($end))) throw new RuntimeException('Invalid business hours configuration');
        if ($staffId !== '') {
            $stmt = $pdo->prepare('SELECT id FROM staff WHERE id = ? AND admin_id = ? AND is_active = 1 AND deleted_at IS NULL');
            $stmt->execute([$staffId, $service['admin_id']]);
            if (!$stmt->fetchColumn()) throw new InvalidArgumentException('Staff member not found');
            $stmt = $pdo->prepare('SELECT * FROM staff_schedules WHERE staff_id = ? ORDER BY day_of_week');
            $stmt->execute([$staffId]);
            $schedules = $stmt->fetchAll();
            if ($schedules) {
                $schedule = null;
                foreach ($schedules as $item) if ((int)$item['day_of_week'] === (int)$day->format('w') && (int)($item['is_available'] ?? 1)) $schedule = $item;
                if (!$schedule) return [];
                $start = $schedule['start_time']; $end = $schedule['end_time'];
            }
        }
        $duration = max(5, (int)($service['duration'] ?? 30));
        $stmt = $pdo->prepare("SELECT time_slot, time, duration, staff_id FROM bookings WHERE admin_id = ? AND date = ? AND status NOT IN ('cancelled','no_show') AND deleted_at IS NULL");
        $stmt->execute([$service['admin_id'], $date]);
        $booked = $stmt->fetchAll();
        $from = new DateTimeImmutable($date . ' ' . trim($start), $zone);
        $until = new DateTimeImmutable($date . ' ' . trim($end), $zone);
        $minimum = $now->modify('+' . max(0, (int)($settings['advanceNotice'] ?? 0)) . ' hours');
        $slots = [];
        for ($slot = $from; $slot->modify("+$duration minutes") <= $until; $slot = $slot->modify('+15 minutes')) {
            if ($slot < $minimum) continue;
            $available = true;
            foreach ($booked as $booking) {
                if ($staffId !== '' && !empty($booking['staff_id']) && $booking['staff_id'] !== $staffId) continue;
                $bookedStart = new DateTimeImmutable($date . ' ' . ($booking['time_slot'] ?: $booking['time']), $zone);
                $bookedEnd = $bookedStart->modify('+' . max(5, (int)$booking['duration']) . ' minutes');
                if ($slot < $bookedEnd && $slot->modify("+$duration minutes") > $bookedStart) { $available = false; break; }
            }
            if ($available) $slots[] = $slot->format('H:i');
        }
        return $slots;
    }

    public static function create(PDO $pdo, array $input): array
    {
        $serviceId = (string)($input['service_id'] ?? '');
        $service = self::service($pdo, $serviceId);
        // 1.14.3 flow customization: per-service intake questions. Validated
        // here, before any write, so a booking can never exist with missing
        // or invalid answers; stored below inside the same transaction.
        $answers = [];
        if (!class_exists('BookMe15')) { $f15 = __DIR__ . '/bookme-15.php'; if (file_exists($f15)) require_once $f15; }
        if (class_exists('BookMe15')) $answers = BookMe15::normalizeAnswers($pdo, $service['admin_id'], $serviceId, $input['answers'] ?? $input['booking_answers'] ?? []);
        $name = trim((string)($input['visitor_name'] ?? $input['customer_name'] ?? $input['name'] ?? ''));
        $email = trim((string)($input['visitor_email'] ?? $input['customer_email'] ?? $input['email'] ?? ''));
        $phone = trim((string)($input['visitor_phone'] ?? $input['customer_phone'] ?? $input['phone'] ?? ''));
        $date = (string)($input['date'] ?? $input['booking_date'] ?? '');
        $time = (string)($input['time_slot'] ?? $input['start_time'] ?? $input['time'] ?? '');
        $staffId = (string)($input['staff_id'] ?? '');
        $branchId = (string)($input['branch_id'] ?? '');
        if ($branchId !== '') {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM bm11_branches WHERE id=? AND admin_id=?");
            try { $chk->execute([$branchId, $service['admin_id']]); $ok = (int)$chk->fetchColumn() > 0; }
            catch (Throwable) { $ok = false; }
            if (!$ok) throw new DomainException('Branch not found for this business');
        }
        if ($name === '' || strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('A name and valid email are required');
        if (!preg_match('/^\d{2}:\d{2}$/', $time)) throw new InvalidArgumentException('Invalid time');
        $settings = get_admin_settings($service['admin_id']);
        $pdo->beginTransaction();
        try {
            // Serialise all booking writers for the same owner before checking overlaps.
            $lock = $pdo->prepare('SELECT id FROM admins WHERE id = ? FOR UPDATE');
            $lock->execute([$service['admin_id']]);
            if (!in_array($time, self::slots($pdo, $serviceId, $date, $staffId), true)) throw new DomainException('This time slot is no longer available');
            $id = generate_token(); $token = generate_token(64);
            $status = !empty($settings['requireApproval']) ? 'pending' : 'confirmed';
            // Branch is recorded when the column exists (schema_1_11.sql);
            // on a database without the migration, fall back to the plain
            // insert instead of failing the whole booking.
            if ($branchId !== '') {
                try {
                    $stmt = $pdo->prepare('INSERT INTO bookings (id, admin_id, branch_id, service_id, service_name, staff_id, date, time, time_slot, duration, customer_name, customer_email, customer_phone, visitor_name, visitor_email, visitor_phone, notes, status, manage_token) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                    $stmt->execute([$id, $service['admin_id'], $branchId, $serviceId, $service['name'], $staffId ?: null, $date, $time, $time, $service['duration'], $name, $email, $phone, $name, $email, $phone, substr((string)($input['notes'] ?? ''), 0, 2000), $status, $token]);
                } catch (Throwable) {
                    $stmt = $pdo->prepare('INSERT INTO bookings (id, admin_id, service_id, service_name, staff_id, date, time, time_slot, duration, customer_name, customer_email, customer_phone, visitor_name, visitor_email, visitor_phone, notes, status, manage_token) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                    $stmt->execute([$id, $service['admin_id'], $serviceId, $service['name'], $staffId ?: null, $date, $time, $time, $service['duration'], $name, $email, $phone, $name, $email, $phone, substr((string)($input['notes'] ?? ''), 0, 2000), $status, $token]);
                }
            } else {
                $stmt = $pdo->prepare('INSERT INTO bookings (id, admin_id, service_id, service_name, staff_id, date, time, time_slot, duration, customer_name, customer_email, customer_phone, visitor_name, visitor_email, visitor_phone, notes, status, manage_token) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                $stmt->execute([$id, $service['admin_id'], $serviceId, $service['name'], $staffId ?: null, $date, $time, $time, $service['duration'], $name, $email, $phone, $name, $email, $phone, substr((string)($input['notes'] ?? ''), 0, 2000), $status, $token]);
            }
            if ($answers && class_exists('BookMe15')) BookMe15::saveAnswers($pdo, $id, $answers);
            $pdo->prepare("INSERT INTO notifications (id, admin_id, type, title, message) VALUES (?, ?, 'booking', 'New booking', ?)")
                ->execute([generate_token(), $service['admin_id'], "$name booked {$service['name']} on $date at $time"]);
            $pdo->commit();
            if (!empty($settings['smtp_host'])) {
                try {
                    require_once __DIR__ . '/mailer.php';
                    $link = app_url('/manage/' . $token);
                    $body = '<p>Your booking is ' . e($status) . '.</p><p>' . e($service['name']) . ': ' . e($date . ' ' . $time) . '</p><p><a href="' . e($link) . '">Manage booking</a></p>';
                    $delivery = (new Mailer($settings))->send($email, 'Booking ' . $status, $body);
                    if (empty($delivery['success'])) error_log('Booking email delivery failed for booking ' . $id);
                } catch (Throwable $exception) { error_log('Booking email: ' . $exception->getMessage()); }
            }
            return ['success'=>true, 'booking_id'=>$id, 'manage_token'=>$token, 'status'=>$status];
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
    }
}
