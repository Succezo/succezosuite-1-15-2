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

$currentView = 'team';
$pageTitle = 'Team';
$csrfToken = csrf_token();
include __DIR__ . '/../templates/layout.php';
?>

<div class="space-y-4">
    <div><h1 class="text-2xl font-bold text-gray-800">Team</h1><p class="text-sm text-gray-500">Staff, their bookings, and leave — previously this page was blank.</p></div>
    <?php
    $staffList=[];
    try{$s=$pdo->prepare("SELECT id, name, email, role, is_active FROM staff WHERE admin_id=? ORDER BY name");$s->execute([$user['id']]);$staffList=$s->fetchAll();}catch(Throwable){ try{$s=$pdo->prepare("SELECT id, name, email FROM staff WHERE admin_id=? ORDER BY name");$s->execute([$user['id']]);$staffList=$s->fetchAll();}catch(Throwable){} }
    $leave=[];
    try{$s=$pdo->prepare("SELECT l.*, st.name AS staff_name FROM bm4_leave_requests l LEFT JOIN staff st ON st.id=l.staff_id WHERE l.admin_id=? ORDER BY l.start_date DESC LIMIT 50");$s->execute([$user['id']]);$leave=$s->fetchAll();}catch(Throwable){}
    ?>
    <div class="bm3d p-5"><h2 class="font-semibold mb-3">Staff (<?= count($staffList) ?>)</h2><?php if(!$staffList): ?><p class="text-sm text-gray-400">No staff yet. Add staff from Bookings → Staff, then they appear here with their leave requests.</p><?php else: foreach($staffList as $m): $cnt=0; try{$s=$pdo->prepare("SELECT COUNT(*) FROM bookings WHERE admin_id=? AND staff_id=?");$s->execute([$user['id'],$m['id']]);$cnt=(int)$s->fetchColumn();}catch(Throwable){} ?><div class="flex justify-between py-2 border-b border-gray-100 text-sm"><span><?= htmlspecialchars($m['name'] ?? '') ?> <span class="text-gray-400">(<?= (int)$cnt ?> bookings)</span></span><span class="text-gray-500"><?= htmlspecialchars($m['role'] ?? '') ?> · <?= htmlspecialchars($m['email'] ?? '') ?></span></div><?php endforeach; endif; ?></div>
    <div class="bm3d p-5"><h2 class="font-semibold mb-3">Leave requests (v4)</h2><?php if(!$leave): ?><p class="text-sm text-gray-400">No leave requests yet. Create them from Growth Hub's API (action=leave) or the team API.</p><?php else: foreach($leave as $l): ?><div class="flex justify-between py-2 border-b border-gray-100 text-sm"><span><?= htmlspecialchars($l['staff_name'] ?? $l['staff_id']) ?> · <?= htmlspecialchars($l['start_date']) ?> → <?= htmlspecialchars($l['end_date']) ?></span><span><?= htmlspecialchars($l['status'] ?? '') ?></span></div><?php endforeach; endif; ?></div>
    <p class="text-sm text-gray-500">Roles and permissions live in <a href="/admin.php?view=roles" class="text-blue-600">Roles</a>. Note: in v2, the Team view itself is super-admin only in the authorization layer — other roles are redirected by that check, which is intentional.</p>
</div>
<?php include __DIR__ . '/../templates/layout_end.php'; ?>
