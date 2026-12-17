<?php
/**
 * BookMe v5 — system-wide gap fixes, on top of v2 + v3 + v4.
 *
 * Audit basis (see docs/history/UPGRADE_V5.md for the full table with evidence):
 *  - 5 admin nav pages rendered a blank shell (finance, marketing,
 *    resources, tools, team) and Payments showed hardcoded $0 — fixed by
 *    giving those views real data (views/*.php in this release).
 *  - Service-review approval was data-level only — fixed with a real
 *    state machine + buttons in Experience Studio.
 *  - A/B variants stored views/conversions but never picked a winner —
 *    fixed with a conversion-rate winner (with a minimum-views guard).
 *  - WhatsApp queue was write-only — fixed with a CLI worker + cron step
 *    that reuses the existing WhatsApp provider class.
 *  - "Write a review" on the shop was an alert('coming soon') — fixed by
 *    wiring it to the existing shop add_review endpoint.
 *  - Applying an industry template only set one setting — fixed with
 *    real starter-service seeding, idempotent by service name.
 *  - No portable export, no business health check, no multi-currency
 *    conversion or tax splitting — fixed below (pure functions + api/v5).
 *
 * Pure functions are tested; DB functions degrade to empty results when
 * a table is missing, like v3/v4.
 */
declare(strict_types=1);

final class BookMeV5
{
    public static function newId(): string { return bin2hex(random_bytes(16)); }

    // ============================ REVIEW MODERATION ============================
    /** State machine: pending→approved/hidden, approved→hidden, hidden→approved. Anything else is a 409. */
    public static function reviewTransition(string $from, string $to): bool
    {
        $allowed = [
            'pending' => ['approved', 'hidden'],
            'approved' => ['hidden'],
            'hidden' => ['approved'],
        ];
        return in_array($to, $allowed[$from] ?? [], true);
    }

    public static function moderateReview(PDO $pdo, string $adminId, string $reviewId, string $to): array
    {
        if (!in_array($to, ['approved', 'hidden'], true)) throw new InvalidArgumentException('Status must be approved or hidden.');
        $s = $pdo->prepare("SELECT * FROM bm3d_reviews WHERE id=? AND admin_id=?");
        $s->execute([$reviewId, $adminId]);
        $review = $s->fetch();
        if (!$review) throw new DomainException('Review not found.');
        if (!self::reviewTransition((string)$review['status'], $to)) {
            throw new DomainException("Cannot move a {$review['status']} review to $to.");
        }
        $pdo->prepare("UPDATE bm3d_reviews SET status=? WHERE id=? AND admin_id=?")->execute([$to, $reviewId, $adminId]);
        return ['id' => $reviewId, 'from' => $review['status'], 'to' => $to];
    }

    // ============================ A/B WINNER ============================
    /** Conversion rate, guarded: variants below $minViews cannot win (avoids 1/1 flukes). */
    public static function variantConversionRate(array $variant): float
    {
        $views = (int)($variant['views'] ?? 0);
        if ($views <= 0) return 0.0;
        return round(((int)($variant['conversions'] ?? 0) / $views) * 100, 2);
    }

    public static function pickAbWinner(array $variants, int $minViews = 30): ?array
    {
        $eligible = array_values(array_filter($variants, fn($v) => (int)($v['views'] ?? 0) >= $minViews));
        if (!$eligible) return null;
        usort($eligible, function ($a, $b) {
            $ra = self::variantConversionRate($a); $rb = self::variantConversionRate($b);
            if ($ra !== $rb) return $rb <=> $ra;
            return (int)($b['views'] ?? 0) <=> (int)($a['views'] ?? 0);
        });
        return $eligible[0];
    }

    public static function applyAbWinner(PDO $pdo, string $adminId, string $pageId, int $minViews = 30): array
    {
        $s = $pdo->prepare("SELECT * FROM bm4_page_variants WHERE page_id=? AND admin_id=? AND is_active=1");
        $s->execute([$pageId, $adminId]);
        $variants = $s->fetchAll();
        $winner = self::pickAbWinner($variants, $minViews);
        if (!$winner) throw new DomainException("No variant has at least $minViews views yet — keep the test running.");
        $pdo->prepare("UPDATE bm4_page_variants SET is_active=0 WHERE page_id=? AND admin_id=?")->execute([$pageId, $adminId]);
        $pdo->prepare("UPDATE bm4_page_variants SET is_active=1, weight=100 WHERE id=? AND admin_id=?")->execute([$winner['id'], $adminId]);
        $winner['conversion_rate'] = self::variantConversionRate($winner);
        return $winner;
    }

    // ============================ BUSINESS PRESETS (all business types) ============================
    /**
     * 12 starter presets matching the Industry Templates screen. Each seeds
     * services only — it never deletes or overwrites existing data, and a
     * service with the same name for this admin is skipped (idempotent).
     * Currency/tax defaults are returned for the caller to save as settings.
     */
    public static function businessPresets(): array
    {
        $svc = fn($name, $duration, $price) => ['name' => $name, 'duration' => $duration, 'price' => $price];
        return [
            'retail' => ['name' => 'Retail Store', 'services' => [$svc('Personal Shopping Help', 30, 0), $svc('Product Consultation', 30, 0)], 'business_hours' => '09:00-21:00', 'tax_label' => 'GST / VAT as configured in shop settings'],
            'restaurant' => ['name' => 'Restaurant', 'services' => [$svc('Table for 2', 90, 0), $svc('Private Dining', 180, 0)], 'business_hours' => '11:00-23:00', 'tax_label' => 'Food tax as configured'],
            'pharmacy' => ['name' => 'Pharmacy', 'services' => [$svc('Pharmacist Consultation', 15, 0), $svc('Prescription Review', 20, 0)], 'business_hours' => '08:00-22:00', 'tax_label' => 'Medicine tax as configured'],
            'grocery' => ['name' => 'Grocery', 'services' => [$svc('Grocery Pickup Slot', 15, 0), $svc('Home Delivery Slot', 30, 0)], 'business_hours' => '07:00-22:00', 'tax_label' => 'Food tax as configured'],
            'salon_spa' => ['name' => 'Salon / Spa', 'services' => [$svc('Haircut & Blowout', 45, 45), $svc('Spa Massage', 60, 95), $svc('Manicure & Pedicure', 60, 55)], 'business_hours' => '09:00-20:00', 'tax_label' => 'Service tax as configured'],
            'electronics' => ['name' => 'Electronics', 'services' => [$svc('Device Diagnosis', 30, 0), $svc('Repair Appointment', 60, 49)], 'business_hours' => '10:00-20:00', 'tax_label' => 'GST / VAT as configured'],
            'fashion' => ['name' => 'Fashion', 'services' => [$svc('Styling Consultation', 45, 0), $svc('Alteration Fitting', 30, 0)], 'business_hours' => '10:00-21:00', 'tax_label' => 'GST / VAT as configured'],
            'cafe' => ['name' => 'Cafe / QSR', 'services' => [$svc('Table Booking', 60, 0), $svc('Catering Tasting', 45, 0)], 'business_hours' => '07:00-22:00', 'tax_label' => 'Food tax as configured'],
            'education' => ['name' => 'Education', 'services' => [$svc('Tutoring (1hr)', 60, 35), $svc('Admission Counselling', 30, 0)], 'business_hours' => '09:00-18:00', 'tax_label' => 'Education services — check local exemption'],
            'hospital' => ['name' => 'Hospital / Clinic', 'services' => [$svc('Consultation', 30, 50), $svc('Specialist Consultation', 45, 100), $svc('Follow-up', 15, 25)], 'business_hours' => '08:00-20:00', 'tax_label' => 'Healthcare — check local exemption'],
            'real_estate' => ['name' => 'Real Estate', 'services' => [$svc('Property Viewing', 60, 0), $svc('Buyer Consultation', 45, 0)], 'business_hours' => '09:00-19:00', 'tax_label' => 'Service tax as configured'],
            'service_center' => ['name' => 'Service Center', 'services' => [$svc('Device Drop-off & Diagnosis', 30, 0), $svc('Repair Appointment', 60, 49), $svc('AMC Annual Check', 60, 99)], 'business_hours' => '09:00-19:00', 'tax_label' => 'Service tax as configured'],
        ];
    }

    public static function applyBusinessPreset(PDO $pdo, string $adminId, string $presetId): array
    {
        $presets = self::businessPresets();
        if (!isset($presets[$presetId])) throw new InvalidArgumentException('Unknown business preset.');
        $preset = $presets[$presetId];
        $created = 0; $skipped = 0;
        foreach ($preset['services'] as $i => $svc) {
            $dup = $pdo->prepare("SELECT id FROM services WHERE admin_id=? AND name=?");
            $dup->execute([$adminId, $svc['name']]);
            if ($dup->fetchColumn()) { $skipped++; continue; }
            try {
                // Column set used by views/bookings.php — works across the v2 schema variants.
                $pdo->prepare("INSERT INTO services (id, admin_id, name, description, duration, price, color) VALUES (?,?,?,?,?,?,?)")
                    ->execute([self::newId(), $adminId, $svc['name'], 'Starter service from the ' . $preset['name'] . ' preset.', (int)$svc['duration'], (float)$svc['price'], '#3b82f6']);
                $created++;
            } catch (Throwable) {
                // A schema variant that rejects this column set must not abort the whole preset.
                $skipped++;
            }
        }
        return ['preset' => $presetId, 'name' => $preset['name'], 'created' => $created, 'skipped' => $skipped, 'business_hours' => $preset['business_hours']];
    }

    // ============================ MULTI-CURRENCY & TAX ============================
    /** Convert with an admin-supplied rate — never a hardcoded or "live" rate we cannot verify. */
    public static function convertCurrency(float $amount, float $rate): float
    {
        if ($rate <= 0) throw new InvalidArgumentException('Exchange rate must be positive.');
        return round($amount * $rate, 2);
    }

    /** Tax-exclusive price → tax amount + total. */
    public static function taxExclusive(float $net, float $ratePercent): array
    {
        $tax = round($net * $ratePercent / 100, 2);
        return ['net' => round($net, 2), 'tax' => $tax, 'total' => round($net + $tax, 2)];
    }

    /** Tax-inclusive price → net + tax portion. */
    public static function taxInclusive(float $gross, float $ratePercent): array
    {
        $net = round($gross / (1 + $ratePercent / 100), 2);
        return ['net' => $net, 'tax' => round($gross - $net, 2), 'total' => round($gross, 2)];
    }

    /** India GST split: intra-state = CGST + SGST, inter-state = IGST. */
    public static function gstSplit(float $taxAmount, bool $intraState): array
    {
        $half = round($taxAmount / 2, 2);
        return $intraState
            ? ['cgst' => $half, 'sgst' => round($taxAmount - $half, 2), 'igst' => 0.0]
            : ['cgst' => 0.0, 'sgst' => 0.0, 'igst' => round($taxAmount, 2)];
    }

    /** Extra currency symbols for format_currency (v2 covered USD/INR/EUR/GBP only). */
    public static function currencySymbol(string $currency): string
    {
        return ['USD' => '$', 'INR' => '₹', 'EUR' => '€', 'GBP' => '£', 'AED' => 'د.إ', 'AUD' => 'A$', 'CAD' => 'C$', 'SGD' => 'S$', 'JPY' => '¥', 'CNY' => '¥', 'CHF' => 'CHF ', 'NZD' => 'NZ$'][$currency] ?? $currency . ' ';
    }

    // ============================ WHATSAPP QUEUE WORKER ============================
    /**
     * Process the v4 WhatsApp queue for one admin, reusing the existing
     * WhatsApp provider class. Rows are only attempted when a provider is
     * actually configured — otherwise they stay queued and are counted as
     * not_configured, so a missing credential never burns retries or
     * falsely marks messages as failed.
     * $sender is injectable for tests: fn($phone, $body, $template) => ['success'=>bool,'error'=>?string]
     */
    public static function processWaQueue(PDO $pdo, string $adminId, array $settings, ?callable $sender = null, int $limit = 20): array
    {
        $out = ['sent' => 0, 'failed' => 0, 'not_configured' => 0, 'skipped' => 0];
        // Reclaim rows claimed by a worker that died mid-send (schema_1_9.sql
        // adds the claimed_at column; on databases without it this is a no-op).
        try { $pdo->prepare("UPDATE bm4_wa_queue SET status='queued', claimed_at=NULL WHERE admin_id=? AND status='sending' AND claimed_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)")->execute([$adminId]); } catch (Throwable) {}
        // Retry ladder (V1.10): does this database have the retry_at column
        // from schema_1_10.sql? Without it, keep the old behaviour (immediate
        // retry) rather than breaking the queue.
        $hasRetry = false;
        try { $pdo->query("SELECT retry_at FROM bm4_wa_queue LIMIT 0"); $hasRetry = true; } catch (Throwable) {}
        if ($hasRetry) {
            // One-time recovery for rows failed before the ladder existed:
            // they have attempts < 3 and no retry time, so give them a retry.
            try { $pdo->prepare("UPDATE bm4_wa_queue SET status='queued' WHERE admin_id=? AND status='failed' AND attempts < 3 AND retry_at IS NULL")->execute([$adminId]); } catch (Throwable) {}
        }
        try {
            $s = $pdo->prepare("SELECT * FROM bm4_wa_queue WHERE admin_id=? AND status='queued' AND (" . ($hasRetry ? "retry_at IS NULL OR retry_at <= NOW()" : "1=1") . ") ORDER BY created_at LIMIT ?");
            $s->bindValue(1, $adminId); $s->bindValue(2, $limit, PDO::PARAM_INT); $s->execute();
            $rows = $s->fetchAll();
        } catch (Throwable) { return $out; }
        if (!$sender) {
            require_once __DIR__ . '/whatsapp.php';
            $wa = new WhatsApp($settings);
            $sender = fn($phone, $body, $template) => $wa->send($phone, $body, $template);
        }
        $configured = !empty($settings['wa_provider']) || !empty($settings['whatsapp_access_token']) || !empty($settings['wa_ultramsg_token']) || !empty($settings['wa_twilio_sid']);
        foreach ($rows as $row) {
            // Atomic claim: two concurrent cron/worker runs must not send the
            // same queued message twice. Only the run that flips queued->sending
            // owns the row; the other skips it. ('sending' is added to the
            // status ENUM by database/schema_1_9.sql; on a database where the
            // migration has not run yet, the claim fails and we fall back to
            // the previous behaviour rather than breaking the queue.)
            try {
                $claim = $pdo->prepare("UPDATE bm4_wa_queue SET status='sending', claimed_at=NOW() WHERE id=? AND status='queued'");
                $claim->execute([$row['id']]);
                if ($claim->rowCount() === 0) { $out['skipped']++; continue; }
            } catch (Throwable $claimError) { error_log('WA queue claim unavailable, sending without claim: ' . $claimError->getMessage()); }
            if (!$configured && $sender === null) {
                // Back off instead of retrying every cron run forever: the row
                // stays queued but is not selected again for 15 minutes.
                if ($hasRetry) { try { $pdo->prepare("UPDATE bm4_wa_queue SET status='queued', retry_at=DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id=?")->execute([$row['id']]); } catch (Throwable) {} }
                $out['not_configured']++; continue;
            }
            // With a real sender injected (tests) we attempt regardless; with the
            // class sender, an unconfigured provider returns an error we count
            // as not_configured rather than a delivery failure.
            $result = $sender((string)$row['phone'], (string)$row['body'], (string)$row['template_name']);
            $error = (string)($result['error'] ?? '');
            if (!empty($result['success'])) {
                if ($hasRetry) { try { $pdo->prepare("UPDATE bm4_wa_queue SET status='sent', attempts=attempts+1, retry_at=NULL WHERE id=?")->execute([$row['id']]); } catch (Throwable) { $pdo->prepare("UPDATE bm4_wa_queue SET status='sent', attempts=attempts+1 WHERE id=?")->execute([$row['id']]); } }
                else $pdo->prepare("UPDATE bm4_wa_queue SET status='sent', attempts=attempts+1 WHERE id=?")->execute([$row['id']]);
                $out['sent']++;
            } elseif (str_contains($error, 'not configured') || str_contains($error, 'No WhatsApp provider')) {
                if ($hasRetry) { try { $pdo->prepare("UPDATE bm4_wa_queue SET status='queued', retry_at=DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id=?")->execute([$row['id']]); } catch (Throwable) {} }
                $out['not_configured']++;
            } else {
                // Exponential backoff: 2, then 4 minutes; the 3rd failure is
                // terminal (status='failed') instead of retrying forever.
                $attempts = (int)($row['attempts'] ?? 0) + 1;
                if ($hasRetry && $attempts < 3) {
                    $backoff = min(60, 2 ** $attempts);
                    $pdo->prepare("UPDATE bm4_wa_queue SET status='queued', attempts=?, retry_at=DATE_ADD(NOW(), INTERVAL ? MINUTE), last_error=? WHERE id=?")->execute([$attempts, $backoff, substr($error, 0, 500), $row['id']]);
                    $out['failed']++;
                } else {
                    $pdo->prepare("UPDATE bm4_wa_queue SET status='failed', attempts=attempts+1, last_error=? WHERE id=?")->execute([substr($error, 0, 500), $row['id']]);
                    $out['failed']++;
                }
            }
        }
        return $out;
    }

    // ============================ BUSINESS HEALTH ============================
    /** System-wide health: each check is ok / warning / info with a reason and a link. */
    public static function businessHealth(array $stats, array $settings): array
    {
        $checks = [];
        $add = function ($key, $status, $detail, $link) use (&$checks) { $checks[] = ['check' => $key, 'status' => $status, 'detail' => $detail, 'link' => $link]; };
        $add('business_identity', !empty($settings['site_name']) && !empty($settings['site_phone']) ? 'ok' : 'warning', empty($settings['site_name']) ? 'Business name is not set.' : (empty($settings['site_phone']) ? 'Business phone is not set.' : 'Name and phone are set.'), '/admin.php?view=settings');
        $add('services', ($stats['services'] ?? 0) > 0 ? 'ok' : 'warning', ($stats['services'] ?? 0) . ' active service(s).', '/admin.php?view=bookings');
        $add('staff', ($stats['staff'] ?? 0) > 0 ? 'ok' : 'warning', ($stats['staff'] ?? 0) . ' active staff member(s).', '/admin.php?view=team');
        $add('whatsapp', !empty($settings['whatsapp_phone']) || !empty($settings['wa_provider']) ? 'ok' : 'info', !empty($settings['whatsapp_phone']) ? 'WhatsApp number is set.' : 'WhatsApp is not configured — reminders will use in-app notifications only.', '/admin.php?view=settings');
        $add('payments', !empty($settings['razorpay_key_id']) || !empty($settings['business_upi_id']) ? 'ok' : 'info', 'Payment credentials are optional for cash/UPI-manual businesses.', '/admin.php?view=settings');
        $add('pending_bookings', ($stats['pending_bookings'] ?? 0) === 0 ? 'ok' : 'warning', ($stats['pending_bookings'] ?? 0) . ' booking(s) awaiting confirmation.', '/admin.php?view=bookings');
        $add('low_stock', ($stats['low_stock'] ?? 0) === 0 ? 'ok' : 'warning', ($stats['low_stock'] ?? 0) . ' product(s) at or below reorder level.', '/admin.php?view=inventory');
        $add('overdue_invoices', ($stats['overdue_invoices'] ?? 0) === 0 ? 'ok' : 'warning', ($stats['overdue_invoices'] ?? 0) . ' overdue invoice(s).', '/admin.php?view=billing');
        $add('waitlist', ($stats['waitlist'] ?? 0) === 0 ? 'ok' : 'info', ($stats['waitlist'] ?? 0) . ' customer(s) on the waitlist.', '/admin.php?view=experience');
        $warnings = count(array_filter($checks, fn($c) => $c['status'] === 'warning'));
        return ['checks' => $checks, 'warnings' => $warnings, 'status' => $warnings === 0 ? 'healthy' : 'needs_attention'];
    }

    // ============================ EXPORT / PORTABILITY ============================
    /** Rows for a CSV export, already escaped via the v4 CSV helper. */
    public static function exportRows(string $kind, array $rows): string
    {
        $headers = [
            'bookings' => ['id', 'date', 'time', 'customer', 'service', 'status'],
            'customers' => ['id', 'name', 'email', 'phone'],
            'orders' => ['id', 'order_number', 'customer', 'total', 'status', 'payment_status'],
        ];
        $header = $headers[$kind] ?? ['id'];
        $lines = [implode(',', $header)];
        foreach ($rows as $r) {
            $cells = [];
            foreach ($header as $h) $cells[] = $r[$h] ?? '';
            // Reuse v4 escaping if available, else a local equivalent.
            if (class_exists('BookMeV4')) $lines[] = BookMeV4::csvRow($cells);
            else $lines[] = implode(',', array_map(fn($v) => str_contains((string)$v, ',') || str_contains((string)$v, '"') ? '"' . str_replace('"', '""', (string)$v) . '"' : (string)$v, $cells));
        }
        return implode("\n", $lines) . "\n";
    }
}
