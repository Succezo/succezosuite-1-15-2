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

$currentView = 'resources';
$pageTitle = 'Resources';
$csrfToken = csrf_token();
include __DIR__ . '/../templates/layout.php';
?>

<div class="space-y-4">
    <div><h1 class="text-2xl font-bold text-gray-800">Resources</h1><p class="text-sm text-gray-500">People, services and products your bookings and orders depend on.</p></div>
    <?php
    $counts=['staff'=>0,'services'=>0,'products'=>0,'resource_bookings'=>0];
    foreach(['staff'=>"SELECT COUNT(*) FROM staff WHERE admin_id=? AND is_active=1",'services'=>"SELECT COUNT(*) FROM services WHERE admin_id=? AND is_active=1",'products'=>"SELECT COUNT(*) FROM products WHERE admin_id=? AND is_active=1",'resource_bookings'=>"SELECT COUNT(*) FROM resource_bookings rb JOIN resource_rooms r ON r.id=rb.resource_id WHERE r.admin_id=?"] as $k=>$sql){ try{$s=$pdo->prepare($sql);$s->execute([$user['id']]);$counts[$k]=(int)$s->fetchColumn();}catch(Throwable){} }
    $staffList=[];
    try{$s=$pdo->prepare("SELECT id, name, email, role FROM staff WHERE admin_id=? ORDER BY name LIMIT 50");$s->execute([$user['id']]);$staffList=$s->fetchAll();}catch(Throwable){ try{$s=$pdo->prepare("SELECT id, name, email FROM staff WHERE admin_id=? ORDER BY name LIMIT 50");$s->execute([$user['id']]);$staffList=$s->fetchAll();}catch(Throwable){} }
    ?>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <?php foreach(['staff'=>'Staff','services'=>'Active services','products'=>'Active products','resource_bookings'=>'Resource bookings'] as $k=>$label): ?><div class="bm3d p-4" data-tilt><p class="text-xs text-gray-500"><?= $label ?></p><p class="text-2xl font-bold"><?= (int)$counts[$k] ?></p></div><?php endforeach; ?>
    </div>
    <div class="bm3d p-5"><h2 class="font-semibold mb-3">Team members</h2><?php if(!$staffList): ?><p class="text-sm text-gray-400">No staff yet — add them from Bookings → Staff, or Team.</p><?php else: foreach($staffList as $m): ?><div class="flex justify-between py-2 border-b border-gray-100 text-sm"><span><?= htmlspecialchars($m['name'] ?? '') ?></span><span class="text-gray-500"><?= htmlspecialchars($m['role'] ?? '') ?> · <?= htmlspecialchars($m['email'] ?? '') ?></span></div><?php endforeach; endif; ?></div>
</div>
<?php include __DIR__ . '/../templates/layout_end.php'; ?>
