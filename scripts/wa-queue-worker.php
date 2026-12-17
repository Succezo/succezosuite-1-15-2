<?php
/**
 * BookMe WhatsApp queue worker (v5) — CLI only.
 *
 * Usage: php scripts/wa-queue-worker.php [admin_id]
 * Without an admin_id it processes every admin with queued rows (max 20 each).
 *
 * Safety: messages are only attempted when a WhatsApp provider is configured
 * for that admin (UltraMsg / Meta / Twilio settings). Without one, rows stay
 * queued and are reported as not_configured — never marked failed, never retried
 * into a dead end. This is a delivery worker, not a message generator: it sends
 * only what an admin already queued through the v4 API / Growth Hub.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/bookme-v5.php';

$pdo = Database::getConnection();
$adminId = $argv[1] ?? null;
$adminIds = [];
if ($adminId) {
    $adminIds = [$adminId];
} else {
    try {
        $s = $pdo->query("SELECT DISTINCT admin_id FROM bm4_wa_queue WHERE status='queued'");
        $adminIds = array_column($s->fetchAll(), 'admin_id');
    } catch (Throwable $e) {
        fwrite(STDERR, "Queue table missing: " . $e->getMessage() . "\n");
        exit(1);
    }
}
$total = ['sent' => 0, 'failed' => 0, 'not_configured' => 0, 'skipped' => 0];
foreach ($adminIds as $id) {
    $settings = function_exists('get_admin_settings') ? get_admin_settings((string)$id) : [];
    $result = BookMeV5::processWaQueue($pdo, (string)$id, $settings);
    echo "admin=$id sent={$result['sent']} failed={$result['failed']} not_configured={$result['not_configured']}\n";
    foreach ($total as $k => $v) $total[$k] += $result[$k];
}
echo json_encode(['admins' => count($adminIds)] + $total) . "\n";
