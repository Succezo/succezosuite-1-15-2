<?php
/**
 * Business 360 (V1.1) — the whole business in one view, from real data.
 * Admin-only by the existing authorization rule (admin/super_admin see
 * all views; other roles do not get this one). Every number comes from
 * BookMe360::aggregate(); revenue lines are shown separately, never summed,
 * to avoid double-counting money that appears in both invoices and orders.
 */
require_once __DIR__ . "/_init.php";
require_once __DIR__ . "/../includes/bookme-v5.php";
require_once __DIR__ . "/../includes/bookme-v6.php";
require_once __DIR__ . "/../includes/bookme-360.php";

$data = BookMe360::aggregate($pdo, (string)$user['id'], $settings ?? []);
$currentView = 'business360'; $pageTitle = 'Business 360';
include __DIR__ . '/../templates/layout.php';
$b = $data['bookings']; $f = $data['finance']; $c = $data['customers']; $inv = $data['inventory']; $t = $data['team']; $m = $data['marketing']; $ig = $data['integrations'];
?>
<div class="space-y-5">
    <div class="bm3d-hero p-6 bm3d-reveal" data-tilt>
        <div class="bm3d-lift relative">
            <span class="bm3d-badge" style="background:rgba(255,255,255,.22);color:#fff;border-color:rgba(255,255,255,.4)">✦ BookMe V1.1 · Business 360</span>
            <h1 class="text-3xl font-bold mt-3">Business 360</h1>
            <p class="opacity-90 mt-2 max-w-2xl">Bookings, customers, money, stock, people, marketing and integrations — one page, all from your live data. Nothing here is a demo number: a metric with no data shows 0, not a placeholder.</p>
        </div>
    </div>

    <div class="bm3d p-5">
        <h2 class="font-bold text-lg">🚀 Setup checklist — <?= (int)$data['onboarding_pct'] ?>% complete</h2>
        <div class="w-full bg-gray-100 rounded-full h-3 mt-3"><div class="bg-brand-600 h-3 rounded-full" style="width:<?= (int)$data['onboarding_pct'] ?>%"></div></div>
        <div class="grid md:grid-cols-2 gap-2 mt-4 text-sm">
            <?php foreach ($data['onboarding'] as $item): ?><div class="flex justify-between py-1 border-b border-gray-100"><span><?= $item['done'] ? '✅' : '⬜' ?> <?= htmlspecialchars($item['step']) ?></span><a href="<?= htmlspecialchars($item['link']) ?>" class="text-blue-600">Open →</a></div><?php endforeach; ?>
        </div>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bm3d p-4" data-tilt><p class="text-xs text-gray-500">Bookings (total)</p><p class="text-2xl font-bold"><?= (int)$b['total'] ?></p><p class="text-xs text-gray-400">Today: <?= (int)$b['today'] ?> · This month: <?= (int)$b['this_month'] ?></p></div>
        <div class="bm3d p-4" data-tilt><p class="text-xs text-gray-500">Bookings by status</p><p class="text-sm font-bold mt-2">Pending <?= (int)$b['pending'] ?> · Confirmed <?= (int)$b['confirmed'] ?> · Completed <?= (int)$b['completed'] ?> · Cancelled <?= (int)$b['cancelled'] ?></p></div>
        <div class="bm3d p-4" data-tilt><p class="text-xs text-gray-500">Customers</p><p class="text-2xl font-bold"><?= (int)$c['total'] ?></p><p class="text-xs text-gray-400">New in 30 days: <?= (int)$c['new_30d'] ?></p></div>
        <div class="bm3d p-4" data-tilt><p class="text-xs text-gray-500">Still receivable</p><p class="text-2xl font-bold text-red-600"><?= format_currency($f['invoices_receivable']) ?></p><p class="text-xs text-gray-400">Overdue invoices: <?= (int)$f['overdue_invoices'] ?></p></div>
    </div>

    <div class="bm3d p-5">
        <h2 class="font-bold text-lg">💰 Money — shown separately, never double-counted</h2>
        <p class="text-sm text-gray-500 mt-1">A payment can appear under both an invoice and an order in this system, so these three lines are <strong>not</strong> added together.</p>
        <div class="grid md:grid-cols-3 gap-3 mt-3 text-sm">
            <div class="border rounded-lg p-4"><p class="text-gray-500">Invoices paid (<?= (int)$f['invoices'] ?> invoices)</p><p class="text-xl font-bold text-green-600"><?= format_currency($f['invoices_paid_amount']) ?></p></div>
            <div class="border rounded-lg p-4"><p class="text-gray-500">Orders paid (<?= (int)$f['orders'] ?> orders)</p><p class="text-xl font-bold text-green-600"><?= format_currency($f['orders_paid_amount']) ?></p></div>
            <div class="border rounded-lg p-4"><p class="text-gray-500">Payments completed</p><p class="text-xl font-bold text-green-600"><?= format_currency($f['payments_completed']) ?></p></div>
        </div>
    </div>

    <div class="grid md:grid-cols-2 gap-4">
        <div class="bm3d p-5"><h2 class="font-bold text-lg">🏆 Top services (by bookings)</h2><?php if (!$data['top_services']): ?><p class="text-sm text-gray-400 mt-2">No bookings yet.</p><?php else: foreach ($data['top_services'] as $s): ?><div class="flex justify-between py-2 border-b border-gray-100 text-sm"><span><?= htmlspecialchars($s['service_name']) ?></span><strong><?= (int)$s['c'] ?> bookings</strong></div><?php endforeach; endif; ?></div>
        <div class="bm3d p-5"><h2 class="font-bold text-lg">🛍️ Top products (by order revenue)</h2><?php if (!$data['top_products']): ?><p class="text-sm text-gray-400 mt-2">No order items yet.</p><?php else: foreach ($data['top_products'] as $p): ?><div class="flex justify-between py-2 border-b border-gray-100 text-sm"><span><?= htmlspecialchars($p['name']) ?> (<?= (int)$p['qty'] ?> sold)</span><strong><?= format_currency($p['revenue']) ?></strong></div><?php endforeach; endif; ?></div>
        <div class="bm3d p-5"><h2 class="font-bold text-lg">📦 Stock &amp; team</h2><p class="text-sm">Products: <?= (int)$inv['products'] ?> · Low stock: <strong><?= (int)$inv['low_stock'] ?></strong> · Out of stock: <strong><?= (int)$inv['out_of_stock'] ?></strong></p><p class="text-sm mt-2">Active staff: <?= (int)$t['staff'] ?> · Active services: <?= (int)$t['services'] ?> · Leave pending: <?= (int)$t['leave_pending'] ?></p><p class="text-sm mt-2"><a href="/admin.php?view=inventory" class="text-blue-600">Inventory →</a> · <a href="/admin.php?view=team" class="text-blue-600">Team →</a></p></div>
        <div class="bm3d p-5"><h2 class="font-bold text-lg">📣 Marketing &amp; reputation</h2><p class="text-sm">Landing pages: <?= (int)$m['landing_pages'] ?> · Coupons: <?= (int)$m['coupons'] ?> · Referrals: <?= (int)$m['referrals'] ?></p><p class="text-sm mt-2">Waitlist: <?= (int)$m['waitlist'] ?> · Reviews awaiting approval: <strong><?= (int)$m['pending_reviews'] ?></strong> · Average approved rating: <?= $m['avg_rating'] === null ? '—' : number_format((float)$m['avg_rating'], 1) . ' ★' ?></p><p class="text-sm mt-2"><a href="/admin.php?view=experience" class="text-blue-600">Approve reviews →</a> · <a href="/admin.php?view=growth" class="text-blue-600">Growth Hub →</a></p></div>
    </div>

    <div class="grid md:grid-cols-2 gap-4">
        <div class="bm3d p-5"><h2 class="font-bold text-lg">🔌 Integrations (v6)</h2><p class="text-sm">Configured: <?= (int)$ig['v6_configured'] ?> · Verified: <?= (int)$ig['v6_verified'] ?> · Legacy rows: <?= (int)$ig['legacy'] ?></p><p class="text-sm mt-2">Deliveries (30 days): sent <?= (int)$ig['deliveries_30d_sent'] ?> · failed <?= (int)$ig['deliveries_30d_failed'] ?></p><p class="text-sm mt-2"><a href="/admin.php?view=integrations_plus" class="text-blue-600">Integration Hub →</a></p></div>
        <div class="bm3d p-5"><h2 class="font-bold text-lg">🩺 Business health (v5)</h2><?php if ($data['health']): ?><p class="text-sm">Status: <strong><?= htmlspecialchars($data['health']['status']) ?></strong> · Warnings: <?= (int)$data['health']['warnings'] ?></p><?php foreach ($data['health']['checks'] as $chk): ?><div class="flex justify-between py-1 border-b border-gray-100 text-sm"><span><?= htmlspecialchars($chk['check']) ?> — <?= htmlspecialchars($chk['detail']) ?></span><a href="<?= htmlspecialchars($chk['link']) ?>" class="text-blue-600">Fix →</a></div><?php endforeach; ?><?php else: ?><p class="text-sm text-gray-400">Health data unavailable.</p><?php endif; ?></div>
    </div>

    <div class="bm3d p-5"><h2 class="font-bold text-lg">🕒 Recent bookings</h2><?php if (!$data['recent_bookings']): ?><p class="text-sm text-gray-400 mt-2">No bookings yet.</p><?php else: foreach ($data['recent_bookings'] as $bk): ?><div class="flex justify-between py-2 border-b border-gray-100 text-sm"><span><?= htmlspecialchars($bk['customer_name'] ?? '') ?> · <?= htmlspecialchars($bk['service_name'] ?? '') ?> · <?= htmlspecialchars($bk['date'] ?? '') ?> <?= htmlspecialchars($bk['time_slot'] ?? '') ?></span><span><?= htmlspecialchars($bk['status'] ?? '') ?></span></div><?php endforeach; endif; ?></div>

    <div class="bm3d p-5"><h2 class="font-bold text-lg">⚙️ System</h2><p class="text-sm">PHP <?= htmlspecialchars($data['system']['php']) ?> · Extensions: <?php foreach ($data['system']['extensions'] as $ext => $ok): ?><span><?= $ok ? '✅' : '❌' ?> <?= htmlspecialchars($ext) ?></span> <?php endforeach; ?></p><p class="text-sm text-gray-500 mt-2">Full JSON for this page: <a href="/api/360.php" class="text-blue-600">/api/360.php</a> (admin session). Print this page for a one-page business review — the sidebar hides on print (v5 print CSS).</p></div>
</div>
<?php include __DIR__ . '/../templates/layout_end.php'; ?>
