<?php
declare(strict_types=1);

/**
 * SuccezoSuite 1.14.3 — Flow customization (Tier 2).
 *
 * Per-service booking questions: a business defines extra intake fields for
 * a service (text, textarea, number, select, checkbox, date); visitors
 * answer them on the booking form; BookingService::create() validates
 * required fields and stores the answers in the same transaction as the
 * booking, so a booking can never exist with invalid or missing answers.
 * Answers are tenant-scoped everywhere: fields belong to one business's
 * service, and answers are readable only through that business's booking.
 */
final class BookMe15
{
    public const TYPES = ['text', 'textarea', 'number', 'select', 'checkbox', 'date'];

    public static function ensureTables(PDO $pdo): void
    {
        $tables = [
            "CREATE TABLE IF NOT EXISTS bm15_service_fields (id VARCHAR(64) PRIMARY KEY, admin_id VARCHAR(64) NOT NULL, service_id VARCHAR(64) NOT NULL, label VARCHAR(200) NOT NULL, field_type VARCHAR(20) NOT NULL DEFAULT 'text', required TINYINT(1) NOT NULL DEFAULT 0, sort_order INT NOT NULL DEFAULT 0, options_json TEXT NOT NULL DEFAULT '[]', is_active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
            "CREATE TABLE IF NOT EXISTS bm15_booking_answers (id VARCHAR(64) PRIMARY KEY, booking_id VARCHAR(64) NOT NULL, field_id VARCHAR(64) NOT NULL, value TEXT NOT NULL DEFAULT '')",
        ];
        foreach ($tables as $sql) { try { $pdo->exec($sql); } catch (Throwable) {} }
        $indexes = [
            "CREATE INDEX bm15_idx_fields_service ON bm15_service_fields (service_id)",
            "CREATE INDEX bm15_idx_answers_booking ON bm15_booking_answers (booking_id)",
        ];
        foreach ($indexes as $sql) { try { $pdo->exec($sql); } catch (Throwable) {} }
    }

    private static function uuid(): string { return bin2hex(random_bytes(16)); }

    private static function assertService(PDO $pdo, string $adminId, string $serviceId): void
    {
        $chk = $pdo->prepare("SELECT COUNT(*) FROM services WHERE id=? AND admin_id=?");
        $chk->execute([$serviceId, $adminId]);
        if ((int)$chk->fetchColumn() === 0) throw new DomainException('Service not found for this business');
    }

    /** Create or update a field. $id updates only a field this business owns. */
    public static function saveField(PDO $pdo, string $adminId, string $serviceId, array $data, ?string $id = null): string
    {
        self::ensureTables($pdo);
        self::assertService($pdo, $adminId, $serviceId);
        $label = trim((string)($data['label'] ?? ''));
        if ($label === '' || mb_strlen($label) > 200) throw new InvalidArgumentException('Field label is required (max 200 characters)');
        $type = (string)($data['field_type'] ?? $data['type'] ?? 'text');
        if (!in_array($type, self::TYPES, true)) throw new InvalidArgumentException('Unknown field type');
        $required = !empty($data['required']) ? 1 : 0;
        $sort = (int)($data['sort_order'] ?? 0);
        $options = [];
        if ($type === 'select') {
            $raw = $data['options'] ?? $data['options_json'] ?? '';
            if (is_string($raw) && str_starts_with(trim($raw), '[')) $options = json_decode($raw, true) ?: [];
            elseif (is_array($raw)) $options = $raw;
            elseif (is_string($raw)) $options = array_values(array_filter(array_map('trim', explode(',', $raw))));
            $options = array_values(array_filter(array_map(fn($o) => mb_substr(trim((string)$o), 0, 200), $options)));
            if (empty($options)) throw new InvalidArgumentException('A select field needs at least one option');
        }
        $optionsJson = json_encode($options);
        if ($id !== null) {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM bm15_service_fields WHERE id=? AND admin_id=? AND service_id=?");
            $chk->execute([$id, $adminId, $serviceId]);
            if ((int)$chk->fetchColumn() === 0) throw new DomainException('Field not found');
            $pdo->prepare("UPDATE bm15_service_fields SET label=?, field_type=?, required=?, sort_order=?, options_json=? WHERE id=?")->execute([$label, $type, $required, $sort, $optionsJson, $id]);
            return $id;
        }
        $fid = self::uuid();
        $pdo->prepare("INSERT INTO bm15_service_fields (id, admin_id, service_id, label, field_type, required, sort_order, options_json) VALUES (?,?,?,?,?,?,?,?)")->execute([$fid, $adminId, $serviceId, $label, $type, $required, $sort, $optionsJson]);
        return $fid;
    }

    public static function deactivateField(PDO $pdo, string $adminId, string $fieldId): bool
    {
        self::ensureTables($pdo);
        $s = $pdo->prepare("UPDATE bm15_service_fields SET is_active=0 WHERE id=? AND admin_id=? AND is_active=1");
        $s->execute([$fieldId, $adminId]);
        return $s->rowCount() === 1;
    }

    public static function listFields(PDO $pdo, string $adminId, string $serviceId): array
    {
        self::ensureTables($pdo);
        try {
            $s = $pdo->prepare("SELECT * FROM bm15_service_fields WHERE admin_id=? AND service_id=? ORDER BY sort_order, created_at");
            $s->execute([$adminId, $serviceId]);
            $rows = $s->fetchAll();
            foreach ($rows as &$r) $r['options'] = json_decode($r['options_json'] ?? '[]', true) ?: [];
            return $rows;
        } catch (Throwable) { return []; }
    }

    /** Active fields only, for visitors. No admin data, just the questions. */
    public static function publicFields(PDO $pdo, string $serviceId): array
    {
        self::ensureTables($pdo);
        try {
            $svc = $pdo->prepare("SELECT COUNT(*) FROM services WHERE id=? AND is_active=1 AND deleted_at IS NULL");
            $svc->execute([$serviceId]);
            if ((int)$svc->fetchColumn() === 0) return [];
            $s = $pdo->prepare("SELECT id, label, field_type, required, sort_order, options_json FROM bm15_service_fields WHERE service_id=? AND is_active=1 ORDER BY sort_order, created_at");
            $s->execute([$serviceId]);
            $rows = $s->fetchAll();
            foreach ($rows as &$r) { $r['options'] = json_decode($r['options_json'] ?? '[]', true) ?: []; unset($r['options_json']); }
            return $rows;
        } catch (Throwable) { return []; }
    }

    /**
     * Validate submitted answers against the service's active fields.
     * Accepts an assoc map (field_id => value), a list of
     * ['field_id','value'] pairs, or a JSON string of either. Unknown
     * field ids are rejected, so answers can never be injected into
     * another business's fields. Returns normalized [field_id, value] rows.
     */
    public static function normalizeAnswers(PDO $pdo, string $adminId, string $serviceId, mixed $answers): array
    {
        self::ensureTables($pdo);
        if (is_string($answers)) $answers = json_decode($answers, true) ?: [];
        if (!is_array($answers)) throw new InvalidArgumentException('Invalid answers');
        $map = [];
        if (array_is_list($answers)) {
            foreach ($answers as $a) if (is_array($a) && isset($a['field_id'])) $map[(string)$a['field_id']] = $a['value'] ?? '';
        } else {
            foreach ($answers as $k => $v) $map[(string)$k] = $v;
        }
        $fields = [];
        try {
            $s = $pdo->prepare("SELECT * FROM bm15_service_fields WHERE admin_id=? AND service_id=? AND is_active=1 ORDER BY sort_order");
            $s->execute([$adminId, $serviceId]);
            foreach ($s->fetchAll() as $f) $fields[(string)$f['id']] = $f;
        } catch (Throwable) { $fields = []; }
        foreach (array_keys($map) as $fid) if (!isset($fields[$fid])) throw new DomainException('Unknown booking field');
        $out = [];
        foreach ($fields as $fid => $f) {
            $present = array_key_exists($fid, $map);
            $raw = $map[$fid] ?? null;
            $label = (string)$f['label'];
            $checked = in_array($raw, ['1', 'true', 'on', 1, true], true);
            if ((int)$f['required'] === 1) {
                if ($f['field_type'] === 'checkbox') { if (!$checked) throw new InvalidArgumentException("'$label' is required"); }
                elseif (!$present || trim((string)$raw) === '') throw new InvalidArgumentException("'$label' is required");
            }
            if (!$present || $raw === null || $raw === '') { if ((int)$f['required'] !== 1) continue; }
            $value = '';
            switch ($f['field_type']) {
                case 'number':
                    if (!is_numeric($raw)) throw new InvalidArgumentException("'$label' must be a number");
                    $value = (string)$raw; break;
                case 'date':
                    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string)$raw)) throw new InvalidArgumentException("'$label' must be a date");
                    $value = (string)$raw; break;
                case 'select': {
                    $opts = json_decode($f['options_json'] ?? '[]', true) ?: [];
                    if (!in_array((string)$raw, array_map('strval', $opts), true)) throw new InvalidArgumentException("'$label' has an invalid option");
                    $value = (string)$raw; break;
                }
                case 'checkbox': $value = $checked ? '1' : '0'; break;
                default:
                    if (mb_strlen((string)$raw) > 2000) throw new InvalidArgumentException("'$label' is too long");
                    $value = trim((string)$raw);
            }
            $out[] = ['field_id' => $fid, 'value' => $value];
        }
        return $out;
    }

    public static function saveAnswers(PDO $pdo, string $bookingId, array $normalized): void
    {
        self::ensureTables($pdo);
        foreach ($normalized as $a) {
            $pdo->prepare("INSERT INTO bm15_booking_answers (id, booking_id, field_id, value) VALUES (?,?,?,?)")->execute([self::uuid(), $bookingId, $a['field_id'], $a['value']]);
        }
    }

    public static function answersForBooking(PDO $pdo, string $adminId, string $bookingId): array
    {
        self::ensureTables($pdo);
        try {
            $s = $pdo->prepare("SELECT a.field_id, a.value, f.label, f.field_type FROM bm15_booking_answers a JOIN bm15_service_fields f ON f.id=a.field_id JOIN bookings b ON b.id=a.booking_id AND b.admin_id=? WHERE a.booking_id=? ORDER BY f.sort_order");
            $s->execute([$adminId, $bookingId]);
            return $s->fetchAll();
        } catch (Throwable) { return []; }
    }
}
