<?php
require_once __DIR__ . "/_init.php";
$pdo = Database::getConnection();
$currentView = 'payments'; $pageTitle = 'Payments';
$csrfToken = csrf_token();
include __DIR__ . '/../templates/layout.php';

$payTotal = 0; $payCount = 0; $byMethod = []; $recent = [];
try {
    $s = $pdo->prepare("SELECT COUNT(*) c, COALESCE(SUM(amount),0) t FROM payments WHERE admin_id=? AND status='completed'");
    $s->execute([$user['id']]); $r = $s->fetch(); $payCount = (int)($r['c'] ?? 0); $payTotal = (float)($r['t'] ?? 0);
} catch (Throwable) {}
try {
    $s = $pdo->prepare("SELECT method, COUNT(*) c, COALESCE(SUM(amount),0) t FROM payments WHERE admin_id=? AND status='completed' GROUP BY method");
    $s->execute([$user['id']]); $byMethod = $s->fetchAll();
} catch (Throwable) {}
try {
    $s = $pdo->prepare("SELECT id, invoice_id, amount, method, currency, status, paid_at FROM payments WHERE admin_id=? ORDER BY COALESCE(paid_at, created_at) DESC LIMIT 20");
    $s->execute([$user['id']]); $recent = $s->fetchAll();
} catch (Throwable) {
    try { $s = $pdo->prepare("SELECT id, amount, method, status FROM payments WHERE admin_id=? ORDER BY created_at DESC LIMIT 20"); $s->execute([$user['id']]); $recent = $s->fetchAll(); } catch (Throwable) {}
}
?>
<div class="space-y-4">
    <div><h1 class="text-2xl font-bold text-gray-800">Payments &amp; Transactions</h1><p class="text-sm text-gray-500">Real payments from the payments table — this page previously showed hardcoded $0 regardless of your data.</p></div>
    <div class="grid grid-cols-3 gap-4">
        <div class="bm3d p-4" data-tilt><div class="text-2xl font-bold text-brand-600"><?= (int)$payCount ?></div><div class="text-xs text-gray-500 mt-1">Completed Transactions</div></div>
        <div class="bm3d p-4" data-tilt><div class="text-2xl font-bold text-green-600"><?= format_currency($payTotal) ?></div><div class="text-xs text-gray-500 mt-1">Completed Revenue</div></div>
        <div class="bm3d p-4" data-tilt><div class="text-2xl font-bold text-orange-600"><?= count($byMethod) ?> methods</div><div class="text-xs text-gray-500 mt-1">Payment Methods Used</div></div>
    </div>
    <?php if ($byMethod): ?><div class="bm3d p-5"><h2 class="font-semibold mb-3">By method</h2><?php foreach ($byMethod as $row): ?><div class="flex justify-between py-2 border-b border-gray-100 text-sm"><span><?= htmlspecialchars($row['method'] ?? '—') ?> (<?= (int)$row['c'] ?>)</span><strong><?= format_currency($row['t'] ?? 0, $row['currency'] ?? null) ?></strong></div><?php endforeach; ?></div><?php endif; ?>
    <div class="bm3d p-5"><h2 class="font-semibold mb-3">Recent transactions</h2><table class="w-full text-sm"><thead class="bg-gray-50"><tr><th class="text-left px-4 py-2">Transaction</th><th class="text-left px-4 py-2">Amount</th><th class="text-left px-4 py-2">Status</th></tr></thead><tbody>
    <?php if (!$recent): ?><tr><td class="px-4 py-3 text-gray-400" colspan="3">No transactions yet. Configure payment gateways in Settings, or record a payment from Billing.</td></tr>
    <?php else: foreach ($recent as $row): ?><tr><td class="px-4 py-2"><?= htmlspecialchars($row['invoice_id'] ?? $row['id']) ?> · <?= htmlspecialchars($row['method'] ?? '') ?></td><td class="px-4 py-2"><?= format_currency($row['amount'] ?? 0, $row['currency'] ?? null) ?></td><td class="px-4 py-2"><?= htmlspecialchars($row['status'] ?? '') ?></td></tr><?php endforeach; endif; ?>
    </tbody></table></div>
</div>
<?php include __DIR__ . '/../templates/layout_end.php'; ?>
