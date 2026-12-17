<?php
/**
 * Customer Portal (public, no login). A customer enters the email + phone
 * from their booking/invoice and sees only their own bookings and invoices.
 * Both must match — one alone returns nothing — so records cannot be
 * enumerated by guessing an email address.
 */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/security_guard.php';
require_once __DIR__ . '/includes/bookme-11.php';
header('X-Robots-Tag: noindex, nofollow');
$pdo = Database::getConnection();
$result = null; $error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    guard_public_booking();
    try { $result = BookMe11::portalLookup($pdo, (string)($_POST['email'] ?? ''), (string)($_POST['phone'] ?? '')); }
    catch (Throwable $e) { $error = $e->getMessage(); }
}
?><!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><meta name="robots" content="noindex, nofollow"><link rel="icon" href="/assets/succezo-logo.png"><title>Customer Portal</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="bg-gray-50 min-h-screen flex items-center justify-center p-4"><main class="bg-white rounded-2xl shadow-xl w-full max-w-lg p-6">
<h1 class="text-xl font-bold">My bookings &amp; invoices</h1><p class="text-sm text-gray-500 mb-4">Enter the email and phone from your booking. Both must match.</p>
<?php if ($error): ?><p class="bg-red-50 text-red-700 p-3 rounded-lg text-sm mb-3"><?= htmlspecialchars($error) ?></p><?php endif; ?>
<form method="post" class="space-y-3"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
<input type="email" name="email" required placeholder="Email" class="w-full px-3 py-2 border rounded-lg text-sm" aria-label="Email">
<input type="tel" name="phone" required placeholder="Phone" class="w-full px-3 py-2 border rounded-lg text-sm" aria-label="Phone">
<button class="bg-blue-600 text-white px-4 py-2 rounded-lg text-sm w-full">View my records</button></form>
<?php if ($result !== null): ?>
<h2 class="font-semibold mt-6 mb-2">Bookings (<?= count($result['bookings']) ?>)</h2>
<?php foreach ($result['bookings'] as $b): ?><div class="py-2 border-b text-sm flex justify-between"><span><?= htmlspecialchars($b['service_name'] ?? '') ?> · <?= htmlspecialchars($b['date'] ?? '') ?> <?= htmlspecialchars($b['time_slot'] ?? '') ?></span><span><?= htmlspecialchars($b['status'] ?? '') ?></span></div><?php endforeach; ?>
<h2 class="font-semibold mt-6 mb-2">Invoices (<?= count($result['invoices']) ?>)</h2>
<?php foreach ($result['invoices'] as $i): ?><div class="py-2 border-b text-sm flex justify-between"><span><?= htmlspecialchars($i['invoice_number'] ?? $i['id']) ?></span><span><?= number_format((float)($i['total_amount'] ?? 0), 2) ?> · <?= htmlspecialchars($i['payment_status'] ?? '') ?></span></div><?php endforeach; ?>
<?php endif; ?>
</main></body></html>
