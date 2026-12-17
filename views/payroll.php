<?php
require_once __DIR__ . '/../includes/bookme-11.php';
$runs = BookMe11::listPayrollRuns($pdo, $user['id']);
$staff = [];
try { $s = $pdo->prepare("SELECT id, name FROM staff WHERE admin_id=? AND is_active=1 ORDER BY name"); $s->execute([$user['id']]); $staff = $s->fetchAll(); } catch (Throwable) {}
$currentView = 'payroll'; $pageTitle = 'Payroll';
include __DIR__ . '/../templates/layout.php';
?>
<div class="space-y-4 max-w-4xl">
<div><h1 class="text-2xl font-bold text-gray-800">Payroll</h1><p class="text-sm text-gray-500">Attendance plus payroll runs. Net pay is always computed server-side (base + overtime − deductions) and can never go negative. Runs are records, not bank payments.</p></div>
<div class="bg-white rounded-xl border p-5"><h2 class="font-semibold mb-3">New payroll run</h2>
<form id="payForm" class="space-y-2 text-sm"><input name="period" required placeholder="Period (e.g. 2026-10)" class="border rounded-lg px-3 py-2" aria-label="Period (e.g. 2026-10)">
<div class="flex gap-2"><select name="staff_id" class="border rounded-lg px-3 py-2 flex-1" aria-label="Staff member"><?php foreach ($staff as $m): ?><option value="<?= htmlspecialchars($m['id']) ?>"><?= htmlspecialchars($m['name']) ?></option><?php endforeach; ?></select><input name="base" type="number" step="0.01" required placeholder="Base pay" class="border rounded-lg px-3 py-2 w-28" aria-label="Base pay"><input name="ot" type="number" step="0.01" placeholder="Overtime pay" class="border rounded-lg px-3 py-2 w-28" aria-label="Overtime pay"><input name="ded" type="number" step="0.01" placeholder="Deductions" class="border rounded-lg px-3 py-2 w-28" aria-label="Deductions"></div>
<button class="bg-brand-600 text-white px-4 py-2 rounded-lg">Create run</button></form></div>
<div class="bg-white rounded-xl border p-5"><h2 class="font-semibold mb-3">Past runs</h2>
<?php if (!$runs): ?><p class="text-sm text-gray-400">No payroll runs yet.</p>
<?php else: foreach ($runs as $r): ?><div class="flex justify-between py-2 border-b border-gray-100 text-sm"><span><?= htmlspecialchars($r['period']) ?></span><span><?= number_format((float)$r['total_net'], 2) ?></span></div><?php endforeach; endif; ?></div>
</div>
<script>
document.getElementById('payForm').onsubmit = async e => { e.preventDefault(); const f = new FormData(e.target); const r = await fetch('/api/v11.php?action=payroll-run', {method:'POST', headers:{'Content-Type':'application/json','X-CSRF-Token':<?= json_encode($csrfToken) ?>}, body: JSON.stringify({period: f.get('period'), items: [{staff_id: f.get('staff_id'), base_pay: parseFloat(f.get('base')), overtime_pay: parseFloat(f.get('ot')||0), deductions: parseFloat(f.get('ded')||0)}]})}); const j = await r.json(); if (j.error) { window.showToast ? showToast(j.error, 'error') : alert(j.error); } else { window.bmReloadWithToast ? bmReloadWithToast('Saved.') : location.reload(); } };
</script>
<?php include __DIR__ . '/../templates/layout_end.php'; ?>
