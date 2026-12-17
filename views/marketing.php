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

$currentView = 'marketing';
$pageTitle = 'Marketing';
$csrfToken = csrf_token();
include __DIR__ . '/../templates/layout.php';
?>

<div class="space-y-4">
    <div><h1 class="text-2xl font-bold text-gray-800">Marketing</h1><p class="text-sm text-gray-500">Coupons, pages, referrals and reviews — the growth levers that already exist, now visible in one place.</p></div>
    <?php
    $counts=['coupons'=>0,'pages'=>0,'referrals'=>0,'pending_reviews'=>0,'orders'=>0];
    foreach(['coupons'=>"SELECT COUNT(*) FROM coupons WHERE admin_id=?",'pages'=>"SELECT COUNT(*) FROM landing_pages WHERE admin_id=?",'referrals'=>"SELECT COUNT(*) FROM bm4_referrals WHERE admin_id=?",'pending_reviews'=>"SELECT COUNT(*) FROM bm3d_reviews WHERE admin_id=? AND status='pending'",'orders'=>"SELECT COUNT(*) FROM orders WHERE admin_id=?"] as $k=>$sql){ try{$s=$pdo->prepare($sql);$s->execute([$user['id']]);$counts[$k]=(int)$s->fetchColumn();}catch(Throwable){} }
    ?>
    <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
        <?php foreach(['coupons'=>'Active coupons','pages'=>'Landing pages','referrals'=>'Referral codes','pending_reviews'=>'Reviews to approve','orders'=>'Shop orders'] as $k=>$label): ?><div class="bm3d p-4" data-tilt><p class="text-xs text-gray-500"><?= $label ?></p><p class="text-2xl font-bold"><?= (int)$counts[$k] ?></p></div><?php endforeach; ?>
    </div>
    <div class="grid md:grid-cols-2 gap-4">
        <div class="bm3d p-5"><h2 class="font-semibold mb-2">Campaign tools</h2><ul class="text-sm space-y-2"><li><a href="/admin.php?view=shop" class="text-blue-600">Shop → Coupons</a> — create and manage discount codes (existing).</li><li><a href="/admin.php?view=landing_builder" class="text-blue-600">Landing Builder</a> — pages, A/B variants and SEO score (v4).</li><li><a href="/admin.php?view=growth" class="text-blue-600">Growth Hub → Calculators</a> — UTM builder and funnel rates (v4).</li><li><a href="/admin.php?view=experience" class="text-blue-600">Experience Studio</a> — approve the <?= (int)$counts['pending_reviews'] ?> pending review(s) (v5 moderation).</li></ul></div>
        <div class="bm3d p-5"><h2 class="font-semibold mb-2">UTM quick builder</h2><p class="text-sm text-gray-500 mb-3">Same calculator as the Growth Hub, without leaving this page.</p><div class="flex gap-2"><input aria-label="https://example.com/book" id="mk-url" type="text" placeholder="https://example.com/book" class="bm3d-input flex-1 border border-gray-300 px-3 py-2 text-sm"><button type="button" class="btn-3d px-4 py-2 bg-gray-900 text-white text-sm" onclick="fetch('/api/v4.php?action=utm&base='+encodeURIComponent(document.getElementById('mk-url').value)+'&source=whatsapp&medium=social&campaign=launch').then(r=>r.json()).then(j=>{document.getElementById('mk-out').textContent=j.url;})">Build</button></div><p id="mk-out" class="text-xs text-gray-500 mt-2 break-all"></p></div>
    </div>
</div>
<?php include __DIR__ . '/../templates/layout_end.php'; ?>
