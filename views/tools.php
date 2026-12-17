<?php
require_once __DIR__ . '/../includes/functions.php';
$pdo = Database::getConnection();
$user = null;
if (!empty($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT id, email, name, role FROM admins WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
}
if (!$user) { header("Location: /login.php"); exit; }

$currentView = 'tools';
$pageTitle = 'Tools';
$csrfToken = csrf_token();
include __DIR__ . '/../templates/layout.php';
?>

<div class="space-y-4">
    <div><h1 class="text-2xl font-bold text-gray-800">Tools</h1><p class="text-sm text-gray-500">Exports, health checks and the new hubs — one toolbox instead of hunting through menus.</p></div>
    <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-4 text-sm">
        <div class="bm3d p-5" data-tilt><h2 class="font-semibold">📊 Business health</h2><p class="text-gray-500 mt-1">Missing identity, staff, payments, low stock and overdue invoices, with a link to fix each one.</p><a href="/api/v5.php?action=health" class="text-blue-600">View health JSON →</a> <span class="text-gray-400">(admin session)</span></div>
        <div class="bm3d p-5" data-tilt><h2 class="font-semibold">📥 Export data (CSV)</h2><p class="text-gray-500 mt-1">Portable exports, capped at 5000 rows. Not a full DB backup — use mysqldump for that.</p><p class="mt-2 space-x-3"><a href="/api/v5.php?action=export&kind=bookings" class="text-blue-600">Bookings</a><a href="/api/v5.php?action=export&kind=customers" class="text-blue-600">Customers</a><a href="/api/v5.php?action=export&kind=orders" class="text-blue-600">Orders</a></p></div>
        <div class="bm3d p-5" data-tilt><h2 class="font-semibold">💬 WhatsApp queue</h2><p class="text-gray-500 mt-1">Queued messages are no longer write-only: the worker (scripts/wa-queue-worker.php, or cron.php) sends them through your configured provider.</p><a href="/api/v5.php?action=wa-queue" class="text-blue-600">View queue JSON →</a></div>
        <div class="bm3d p-5" data-tilt><h2 class="font-semibold">🚀 Growth Hub</h2><p class="text-gray-500 mt-1">Recurring series, gift cards, referrals, check-in, calculators and A/B winner picking.</p><a href="/admin.php?view=growth" class="text-blue-600">Open Growth Hub →</a></div>
        <div class="bm3d p-5" data-tilt><h2 class="font-semibold">✨ Experience Studio</h2><p class="text-gray-500 mt-1">3D/motion controls, waitlist, and service-review moderation (approve / hide).</p><a href="/admin.php?view=experience" class="text-blue-600">Open Experience Studio →</a></div>
        <div class="bm3d p-5" data-tilt><h2 class="font-semibold">📦 Sync product stock (V1.4)</h2><p class="text-gray-500 mt-1">POS/inventory and shop kept two stock columns that could diverge. This one-time repair sets both to the lower value (never increases stock) for your products.</p><button type="button" onclick="bm14SyncStock()" class="text-blue-600">Sync stock now →</button><p id="bm14-sync-out" class="text-xs text-gray-500 mt-1"></p><script>async function bm14SyncStock(){const csrf=document.querySelector('meta[name="csrf-token"]')?.content||'';const out=document.getElementById('bm14-sync-out');out.textContent='Syncing…';const r=await fetch('/api/v13.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify({action:'sync-stock'})});const j=await r.json();out.textContent=j.ok?(j.products_fixed+' products synced. '+j.note):('Failed: '+(j.error||'unknown'));}</script></div>
        <div class="bm3d p-5" data-tilt><h2 class="font-semibold">💾 Backup &amp; Restore</h2><p class="text-gray-500 mt-1">Full database SQL backup (V1.3), not just CSV exports. Restore requires your password + confirmation.</p><a href="/admin.php?view=backup" class="text-blue-600">Open Backup →</a></div>
        <div class="bm3d p-5" data-tilt><h2 class="font-semibold">📋 Audit Log</h2><p class="text-gray-500 mt-1">Logins, OAuth, 2FA and webhook approvals for this business, filterable and exportable (V1.3).</p><a href="/admin.php?view=audit" class="text-blue-600">Open Audit Log →</a></div>
        <div class="bm3d p-5" data-tilt><h2 class="font-semibold">🛡️ Security &amp; 2FA</h2><p class="text-gray-500 mt-1">TOTP two-factor authentication with backup codes (V1.3).</p><a href="/admin.php?view=security" class="text-blue-600">Open Security →</a></div>
        <div class="bm3d p-5" data-tilt><h2 class="font-semibold">💱 Live FX rates</h2><p class="text-gray-500 mt-1">Live rates from a public rate API (V1.3). If it is unavailable, use the admin-supplied rate in the calculators — never a stale rate presented as live.</p><a href="/api/v13.php?action=fx-live&base=USD" class="text-blue-600">USD rates (JSON) →</a> · <a href="/api/v13.php?action=gateway-check" class="text-blue-600">Razorpay live check →</a></div>
        <div class="bm3d p-5" data-tilt><h2 class="font-semibold">🖨️ Print-friendly</h2><p class="text-gray-500 mt-1">Invoice and receipt pages hide the sidebar and topbar when printing (v5 print CSS).</p><p class="text-gray-500">Use your browser's Print (Ctrl/Cmd+P) on any billing page.</p></div>
    </div>
</div>
<?php include __DIR__ . '/../templates/layout_end.php'; ?>
