<?php
require_once __DIR__ . "/_init.php";
require_once __DIR__ . "/../includes/bookme-v3.php";
require_once __DIR__ . "/../includes/bookme-v4.php";
$v3Extras = BookMeV3::dashboardExtras($pdo, (string)$user['id']);

$today = today();
$todayBookings = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE admin_id = ? AND date = ?");
$todayBookings->execute([$user['id'], $today]);
$todayCount = $todayBookings->fetchColumn();

$pendingBookings = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE admin_id = ? AND status = 'pending'");
$pendingBookings->execute([$user['id']]);
$pendingCount = $pendingBookings->fetchColumn();

// V1.2: revenue is money actually collected (paid_amount), not the total of
// invoices that happen to have a paid_at timestamp set by one code path.
$totalRevenue = $pdo->prepare("SELECT COALESCE(SUM(paid_amount), 0) FROM invoices WHERE admin_id = ?");
$totalRevenue->execute([$user['id']]);
$revenue = $totalRevenue->fetchColumn();

$activeServices = $pdo->prepare("SELECT COUNT(*) FROM services WHERE admin_id = ? AND is_active = 1");
$activeServices->execute([$user['id']]);
$serviceCount = $activeServices->fetchColumn();

$recent = $pdo->prepare("SELECT b.*, s.name as service_name FROM bookings b LEFT JOIN services s ON b.service_id=s.id WHERE b.admin_id = ? ORDER BY b.created_at DESC LIMIT 10");
$recent->execute([$user['id']]);
$recentBookings = $recent->fetchAll();

$v4Stats = ['pending_bookings' => (int)$pendingCount, 'waitlist' => (int)$v3Extras['waitlist'], 'pending_reviews' => (int)$v3Extras['pending_reviews'], 'low_stock' => 0, 'overdue_invoices' => 0];
try { $ls = $pdo->prepare("SELECT COUNT(*) FROM products WHERE admin_id=? AND stock_quantity <= reorder_level"); $ls->execute([$user['id']]); $v4Stats['low_stock'] = (int)$ls->fetchColumn(); } catch (Throwable) {}
try { $oi = $pdo->prepare("SELECT COUNT(*) FROM invoices WHERE admin_id=? AND payment_status IN ('pending','partial','overdue') AND due_date < CURDATE()"); $oi->execute([$user['id']]); $v4Stats['overdue_invoices'] = (int)$oi->fetchColumn(); } catch (Throwable) {}
$v4Actions = BookMeV4::nextBestActions($v4Stats);
$currentView = 'dashboard'; $pageTitle = 'Dashboard';
include __DIR__ . '/../templates/layout.php';
?>
<div class="space-y-4 bm3d-scene">
    <span class="bm3d-orb bm3d-orb--a" aria-hidden="true"></span>
    <span class="bm3d-orb bm3d-orb--b" aria-hidden="true"></span>
    <div class="workspace-hero">
        <div class="workspace-eyebrow">Your business, at a glance</div>
        <h1 class="text-2xl font-bold text-gray-800">Dashboard</h1>
        <p>Welcome back, <?= htmlspecialchars($user['name']) ?>. Keep track of appointments, customers and business activity in one place.</p>
        <div class="flex flex-wrap gap-2 mt-4">
            <a href="/admin.php?view=bookings" class="bmu-btn bmu-btn--primary">📅 Bookings</a>
            <a href="/pos/index.php" class="bmu-btn bmu-btn--ghost">🛒 Open POS</a>
            <a href="/admin.php?view=business360" class="bmu-btn bmu-btn--ghost">📊 Business 360</a>
            <a href="/admin.php?view=growth" class="bmu-btn bmu-btn--ghost">🚀 Growth Hub</a>
        </div>
        <div class="workspace-orbit" aria-hidden="true"></div>
    </div>
    <div class="workspace-stats grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bm3d bm3d-kpi bg-white rounded-xl p-4 border border-gray-100" data-tilt>
            <p class="text-xs text-gray-500">Today's Bookings</p>
            <p class="text-2xl font-bold text-blue-600"><span data-count-to="<?= (int)$todayCount ?>"><?= (int)$todayCount ?></span></p><span class="bm3d-kpi-bar" aria-hidden="true"></span>
        </div>
        <div class="bm3d bm3d-kpi bg-white rounded-xl p-4 border border-gray-100" data-tilt>
            <p class="text-xs text-gray-500">Pending</p>
            <p class="text-2xl font-bold text-amber-600"><span data-count-to="<?= (int)$pendingCount ?>"><?= (int)$pendingCount ?></span></p><span class="bm3d-kpi-bar" aria-hidden="true"></span>
        </div>
        <div class="bm3d bm3d-kpi bg-white rounded-xl p-4 border border-gray-100" data-tilt>
            <p class="text-xs text-gray-500">Revenue</p>
            <p class="text-2xl font-bold text-green-600"><?= format_currency($revenue) ?></p>
        </div>
        <div class="bm3d bm3d-kpi bg-white rounded-xl p-4 border border-gray-100" data-tilt>
            <p class="text-xs text-gray-500">Active Services</p>
            <p class="text-2xl font-bold text-purple-600"><span data-count-to="<?= (int)$serviceCount ?>"><?= (int)$serviceCount ?></span></p><span class="bm3d-kpi-bar" aria-hidden="true"></span>
        </div>
    </div>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bm3d p-4" data-tilt><p class="text-xs text-gray-500">Waitlist (waiting)</p><p class="text-2xl font-bold text-rose-600"><span data-count-to="<?= (int)$v3Extras['waitlist'] ?>"><?= (int)$v3Extras['waitlist'] ?></span></p><p class="text-xs text-gray-400">Full days, kept warm — see Experience Studio</p></div>
        <div class="bm3d p-4" data-tilt><p class="text-xs text-gray-500">Reviews awaiting approval</p><p class="text-2xl font-bold text-violet-600"><span data-count-to="<?= (int)$v3Extras['pending_reviews'] ?>"><?= (int)$v3Extras['pending_reviews'] ?></span></p><p class="text-xs text-gray-400">Nothing publishes until you approve it</p></div>
        <div class="bm3d p-4" data-tilt><p class="text-xs text-gray-500">Average approved rating</p><p class="text-2xl font-bold text-amber-600"><?= $v3Extras['avg_rating'] === null ? '—' : number_format((float)$v3Extras['avg_rating'], 1) . ' ★' ?></p><p class="text-xs text-gray-400">Approved reviews only</p></div>
        <div class="bm3d p-4" data-tilt><p class="text-xs text-gray-500">Loyalty customers</p><p class="text-2xl font-bold text-emerald-600"><span data-count-to="<?= (int)$v3Extras['loyalty_customers'] ?>"><?= (int)$v3Extras['loyalty_customers'] ?></span></p><p class="text-xs text-gray-400">1 point per ₹/$10 spent</p></div>
    </div>
    <div class="bm3d p-5">
        <h3 class="font-semibold text-gray-800">Next best actions <span class="bm3d-badge">rule-based</span></h3>
        <?php foreach ($v4Actions as $a): ?>
        <div class="bm3d-row py-2 border-b border-gray-100 last:border-0 text-sm">
            <strong><?= htmlspecialchars($a['title']) ?></strong> <span class="bm3d-badge"><?= htmlspecialchars($a['priority']) ?></span><br>
            <span class="text-gray-500"><?= htmlspecialchars($a['why']) ?></span> <a href="<?= htmlspecialchars($a['link']) ?>">Open →</a>
        </div>
        <?php endforeach; ?>
    </div>
    <div class="bm3d p-5">
        <h3 class="font-semibold text-gray-800">Business health <span class="bm3d-badge">v5</span></h3>
        <p class="text-sm text-gray-500 mt-1">Identity, services, staff, WhatsApp, payments, pending bookings, low stock and overdue invoices — each with a link to fix it. <a href="/admin.php?view=tools">Open Tools →</a> or <a href="/api/v5.php?action=health">view the health report →</a></p>
    </div>
    <div class="bg-white rounded-xl border border-gray-100 overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800">Recent Bookings</h3>
        </div>
        <?php if (empty($recentBookings)): ?>
        <div class="p-8 text-center text-gray-400 text-sm">No bookings yet</div>
        <?php else: ?>
        <div class="divide-y divide-gray-100">
        <?php foreach ($recentBookings as $b): ?>
        <div class="bm3d-row px-5 py-3 flex items-center justify-between hover:bg-gray-50">
            <div>
                <p class="text-sm font-medium text-gray-800"><?= htmlspecialchars($b['visitor_name']) ?></p>
                <p class="text-xs text-gray-500"><?= htmlspecialchars($b['service_name'] ?? 'N/A') ?> &middot; <?= htmlspecialchars($b['date']) ?> at <?= htmlspecialchars($b['time_slot']) ?></p>
            </div>
            <span class="px-2 py-1 rounded-full text-xs font-medium
                <?= $b['status'] === 'confirmed' ? 'bg-green-100 text-green-700' : ($b['status'] === 'pending' ? 'bg-amber-100 text-amber-700' : 'bg-gray-100 text-gray-600') ?>">
                <?= htmlspecialchars(ucfirst($b['status'])) ?>
            </span>
        </div>
        <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
