<?php
require_once __DIR__ . '/../includes/bookme-11.php';
$branches = BookMe11::branchReport($pdo, $user['id']);
$warehouses = BookMe11::listWarehouses($pdo, $user['id']);
$currentView = 'branches'; $pageTitle = 'Branches & Warehouses';
include __DIR__ . '/../templates/layout.php';
?>
<div class="space-y-4 max-w-4xl">
<div><h1 class="text-2xl font-bold text-gray-800">Branches &amp; Warehouses</h1><p class="text-sm text-gray-500">Tier 1 multi-location + Tier 2 warehousing. Branches scope bookings (run database/schema_1_11.sql once so bookings carry a branch) and branch stock; warehouses hold stock that moves between locations.</p></div>
<div class="bg-white rounded-xl border p-5"><h2 class="font-semibold mb-3">New branch</h2>
<form id="branchForm" class="flex flex-wrap gap-2"><input name="name" required placeholder="Branch name" class="border rounded-lg px-3 py-2 text-sm" aria-label="Branch name"><input name="address" placeholder="Address" class="border rounded-lg px-3 py-2 text-sm" aria-label="Address"><input name="phone" placeholder="Phone" class="border rounded-lg px-3 py-2 text-sm" aria-label="Phone"><button class="bg-brand-600 text-white px-4 py-2 rounded-lg text-sm">Add branch</button></form></div>
<div class="bg-white rounded-xl border p-5"><h2 class="font-semibold mb-3">Branches (<?= count($branches) ?>)</h2>
<?php if (!$branches): ?><p class="text-sm text-gray-400">No branches yet. Your main business is the default location until you add one.</p>
<?php else: foreach ($branches as $b): ?><div class="flex justify-between py-2 border-b border-gray-100 text-sm"><span><?= htmlspecialchars($b['name']) ?> <span class="text-gray-400"><?= htmlspecialchars($b['address'] ?? '') ?></span></span><span class="text-gray-500"><?= (int)($b['bookings'] ?? 0) ?> bookings</span></div><?php endforeach; endif; ?></div>
<div class="bg-white rounded-xl border p-5"><h2 class="font-semibold mb-3">Set branch stock</h2>
<form id="stockForm" class="flex flex-wrap gap-2 text-sm"><select name="branch_id" class="border rounded-lg px-3 py-2" aria-label="Branch"><?php foreach ($branches as $b): ?><option value="<?= htmlspecialchars($b['id']) ?>"><?= htmlspecialchars($b['name']) ?></option><?php endforeach; ?></select><input name="product_id" required placeholder="Product ID" class="border rounded-lg px-3 py-2" aria-label="Product ID"><input name="stock" type="number" min="0" required placeholder="Stock" class="border rounded-lg px-3 py-2 w-24" aria-label="Stock"><button class="bg-brand-600 text-white px-4 py-2 rounded-lg">Set stock</button></form>
<p class="text-xs text-gray-400 mt-2">The product must belong to this business; an unknown product is rejected, not silently recorded.</p></div>
<div class="bg-white rounded-xl border p-5"><h2 class="font-semibold mb-3">Move stock between warehouses</h2>
<form id="transferForm" class="flex flex-wrap gap-2 text-sm"><input name="product_id" required placeholder="Product ID" class="border rounded-lg px-3 py-2" aria-label="Product ID"><select name="from" class="border rounded-lg px-3 py-2" aria-label="From warehouse"><?php foreach ($warehouses as $w): ?><option value="<?= htmlspecialchars($w['id']) ?>"><?= htmlspecialchars($w['name']) ?></option><?php endforeach; ?></select><select name="to" class="border rounded-lg px-3 py-2" aria-label="To warehouse"><?php foreach ($warehouses as $w): ?><option value="<?= htmlspecialchars($w['id']) ?>"><?= htmlspecialchars($w['name']) ?></option><?php endforeach; ?></select><input name="qty" type="number" min="1" required placeholder="Qty" class="border rounded-lg px-3 py-2 w-20" aria-label="Qty"><button class="bg-brand-600 text-white px-4 py-2 rounded-lg">Transfer</button></form></div>
<div class="bg-white rounded-xl border p-5"><h2 class="font-semibold mb-3">New warehouse</h2>
<form id="whForm" class="flex flex-wrap gap-2"><input name="name" required placeholder="Warehouse name" class="border rounded-lg px-3 py-2 text-sm" aria-label="Warehouse name"><input name="address" placeholder="Address" class="border rounded-lg px-3 py-2 text-sm" aria-label="Address"><button class="bg-brand-600 text-white px-4 py-2 rounded-lg text-sm">Add warehouse</button></form>
<?php foreach ($warehouses as $w): ?><div class="py-2 border-b border-gray-100 text-sm"><?= htmlspecialchars($w['name']) ?></div><?php endforeach; ?></div>
</div>
<script>
async function post(action, body){ const r = await fetch('/api/v11.php?action='+action, {method:'POST', headers:{'Content-Type':'application/json','X-CSRF-Token':<?= json_encode($csrfToken) ?>}, body: JSON.stringify(body)}); const j = await r.json(); if (j.error) { window.showToast ? showToast(j.error, 'error') : alert(j.error); } else { window.bmReloadWithToast ? bmReloadWithToast('Saved.') : location.reload(); }
document.getElementById('branchForm').onsubmit = e => { e.preventDefault(); const f = new FormData(e.target); post('branch-create', {name: f.get('name'), address: f.get('address'), phone: f.get('phone')}); };
document.getElementById('whForm').onsubmit = e => { e.preventDefault(); const f = new FormData(e.target); post('warehouse-create', {name: f.get('name'), address: f.get('address')}); };
document.getElementById('stockForm').onsubmit = e => { e.preventDefault(); const f = new FormData(e.target); post('branch-stock', {branch_id: f.get('branch_id'), product_id: f.get('product_id'), stock: parseInt(f.get('stock'))}); };
document.getElementById('transferForm').onsubmit = e => { e.preventDefault(); const f = new FormData(e.target); post('warehouse-transfer', {product_id: f.get('product_id'), from: f.get('from'), to: f.get('to'), qty: parseInt(f.get('qty'))}); };
</script>
<?php include __DIR__ . '/../templates/layout_end.php'; ?>
