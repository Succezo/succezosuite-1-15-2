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

$currentView = 'finance';
$pageTitle = 'Finance';
$csrfToken = csrf_token();
include __DIR__ . '/../templates/layout.php';
?>

<div class="space-y-4">
    <div><h1 class="text-2xl font-bold text-gray-800">Finance</h1><p class="text-sm text-gray-500">Invoices, payments and what is still owed — from your real data, not placeholders.</p></div>
    <?php
    $inv = ['total'=>0,'paid'=>0,'pending'=>0,'overdue'=>0,'receivable'=>0];
    try { $s=$pdo->prepare("SELECT COUNT(*) c, COALESCE(SUM(total_amount),0) t, COALESCE(SUM(paid_amount),0) p FROM invoices WHERE admin_id=?"); $s->execute([$user['id']]); $r=$s->fetch(); $inv['total']=(int)($r['c']??0); $inv['receivable']=max(0,(float)($r['t']??0)-(float)($r['p']??0)); } catch (Throwable) {}
    try { $s=$pdo->prepare("SELECT payment_status, COUNT(*) c FROM invoices WHERE admin_id=? GROUP BY payment_status"); $s->execute([$user['id']]); foreach($s->fetchAll() as $row){ if(($row['payment_status']??'')==='paid') $inv['paid']=(int)$row['c']; if(($row['payment_status']??'')==='pending') $inv['pending']=(int)$row['c']; if(($row['payment_status']??'')==='overdue') $inv['overdue']=(int)$row['c']; } } catch (Throwable) {}
    $payByMethod=[]; $payTotal=0;
    try { $s=$pdo->prepare("SELECT method, COUNT(*) c, COALESCE(SUM(amount),0) t FROM payments WHERE admin_id=? AND status='completed' GROUP BY method"); $s->execute([$user['id']]); $payByMethod=$s->fetchAll(); foreach($payByMethod as $row) $payTotal+=(float)($row['t']??0); } catch (Throwable) {}
    $recent=[];
    try { $s=$pdo->prepare("SELECT id, invoice_id, amount, method, currency, status, paid_at FROM payments WHERE admin_id=? ORDER BY COALESCE(paid_at, created_at) DESC LIMIT 20"); $s->execute([$user['id']]); $recent=$s->fetchAll(); } catch (Throwable) { try { $s=$pdo->prepare("SELECT id, amount, method, status FROM payments WHERE admin_id=? ORDER BY created_at DESC LIMIT 20"); $s->execute([$user['id']]); $recent=$s->fetchAll(); } catch (Throwable) {} }
    ?>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bm3d p-4" data-tilt><p class="text-xs text-gray-500">Invoices</p><p class="text-2xl font-bold"><?= (int)$inv['total'] ?></p></div>
        <div class="bm3d p-4" data-tilt><p class="text-xs text-gray-500">Paid invoices</p><p class="text-2xl font-bold text-green-600"><?= (int)$inv['paid'] ?></p></div>
        <div class="bm3d p-4" data-tilt><p class="text-xs text-gray-500">Pending / Overdue</p><p class="text-2xl font-bold text-amber-600"><?= (int)$inv['pending'] ?> / <?= (int)$inv['overdue'] ?></p></div>
        <div class="bm3d p-4" data-tilt><p class="text-xs text-gray-500">Still receivable</p><p class="text-2xl font-bold text-red-600"><?= format_currency($inv['receivable']) ?></p></div>
    </div>
    <div class="grid md:grid-cols-2 gap-4">
        <div class="bm3d p-5"><h2 class="font-semibold mb-3">Payments by method (completed)</h2><?php if(!$payByMethod): ?><p class="text-sm text-gray-400">No completed payments yet.</p><?php else: foreach($payByMethod as $row): ?><div class="flex justify-between py-2 border-b border-gray-100 text-sm"><span><?= htmlspecialchars($row['method'] ?? '—') ?> (<?= (int)$row['c'] ?>)</span><strong><?= format_currency($row['t'] ?? 0, $row['currency'] ?? null) ?></strong></div><?php endforeach; endif; ?><p class="text-sm font-bold mt-3">Total completed: <?= format_currency($payTotal) ?></p></div>
        <div class="bm3d p-5"><h2 class="font-semibold mb-3">Recent payments</h2><?php if(!$recent): ?><p class="text-sm text-gray-400">No payments recorded yet. Record one from Billing.</p><?php else: foreach($recent as $row): ?><div class="flex justify-between py-2 border-b border-gray-100 text-sm"><span><?= htmlspecialchars($row['method'] ?? '—') ?> · <?= htmlspecialchars($row['status'] ?? '') ?></span><strong><?= format_currency($row['amount'] ?? 0, $row['currency'] ?? null) ?></strong></div><?php endforeach; endif; ?><a href="/admin.php?view=billing" class="text-sm text-blue-600">Open Billing →</a></div>
    </div>
</div>
<?php include __DIR__ . '/../templates/layout_end.php'; ?>
