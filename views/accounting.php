<?php
require_once __DIR__ . '/../includes/bookme-11.php';
$pl = BookMe11::profitLoss($pdo, $user['id']);
$bs = BookMe11::balanceSheet($pdo, $user['id']);
$tb = BookMe11::trialBalance($pdo, $user['id']);
$expenses = BookMe11::listExpenses($pdo, $user['id']);
$currentView = 'accounting'; $pageTitle = 'Accounting';
include __DIR__ . '/../templates/layout.php';
?>
<div class="space-y-4 max-w-4xl">
<div><h1 class="text-2xl font-bold text-gray-800">Accounting</h1><p class="text-sm text-gray-500">Double-entry journals (unbalanced entries are rejected), trial balance, P&amp;L, balance sheet, expenses, GST summary and currency rates. This is a summary for filing, not a filing itself.</p></div>
<div class="grid grid-cols-3 gap-3">
<div class="bg-white rounded-xl border p-4"><div class="text-xs text-gray-500">Income</div><div class="text-xl font-bold"><?= number_format($pl['income'], 2) ?></div></div>
<div class="bg-white rounded-xl border p-4"><div class="text-xs text-gray-500">Expenses</div><div class="text-xl font-bold"><?= number_format($pl['expense'], 2) ?></div></div>
<div class="bg-white rounded-xl border p-4"><div class="text-xs text-gray-500">Profit</div><div class="text-xl font-bold"><?= number_format($pl['profit'], 2) ?></div></div>
</div>
<div class="bg-white rounded-xl border p-5 text-sm">Balance sheet: assets <?= number_format($bs['assets'], 2) ?> · liabilities <?= number_format($bs['liabilities'], 2) ?> · equity <?= number_format($bs['equity'], 2) ?> · <?= $bs['balanced'] ? 'balanced ✓' : 'OUT OF BALANCE — check journals' ?></div>
<div class="bg-white rounded-xl border p-5"><h2 class="font-semibold mb-3">New journal entry (debits must equal credits)</h2>
<form id="journalForm" class="space-y-2 text-sm"><input name="memo" placeholder="Memo" class="border rounded-lg px-3 py-2 w-full" aria-label="Memo">
<div class="flex gap-2"><input name="a1" placeholder="Account code (e.g. 1000)" class="border rounded-lg px-3 py-2 flex-1" aria-label="Account code (e.g. 1000)"><input name="d1" type="number" step="0.01" placeholder="Debit" class="border rounded-lg px-3 py-2 w-28" aria-label="Debit"><input name="c1" type="number" step="0.01" placeholder="Credit" class="border rounded-lg px-3 py-2 w-28" aria-label="Credit"></div>
<div class="flex gap-2"><input name="a2" placeholder="Account code (e.g. 4000)" class="border rounded-lg px-3 py-2 flex-1" aria-label="Account code (e.g. 4000)"><input name="d2" type="number" step="0.01" placeholder="Debit" class="border rounded-lg px-3 py-2 w-28" aria-label="Debit"><input name="c2" type="number" step="0.01" placeholder="Credit" class="border rounded-lg px-3 py-2 w-28" aria-label="Credit"></div>
<button class="bg-brand-600 text-white px-4 py-2 rounded-lg">Post entry</button></form>
<p class="text-xs text-gray-400 mt-2">Chart: 1000 Cash, 1100 Bank, 1200 Receivables, 2000 Payables, 3000 Capital, 4000 Sales, 4100 Services, 5000 Cost of Sales, 6000 Rent, 6100 Salaries, 6200 Utilities, 6300 Purchases.</p></div>
<div class="bg-white rounded-xl border p-5"><h2 class="font-semibold mb-3">New expense</h2>
<form id="expenseForm" class="flex flex-wrap gap-2 text-sm"><input name="category" required placeholder="Category" class="border rounded-lg px-3 py-2" aria-label="Category"><input name="amount" type="number" step="0.01" required placeholder="Amount" class="border rounded-lg px-3 py-2 w-28" aria-label="Amount"><input name="vendor" placeholder="Vendor" class="border rounded-lg px-3 py-2" aria-label="Vendor"><input name="date" type="date" class="border rounded-lg px-3 py-2" aria-label="Date"><button class="bg-brand-600 text-white px-4 py-2 rounded-lg">Add expense</button></form>
<?php foreach ($expenses as $e): ?><div class="flex justify-between py-2 border-b border-gray-100 text-sm"><span><?= htmlspecialchars($e['category']) ?> · <?= htmlspecialchars($e['vendor'] ?? '') ?></span><span><?= number_format((float)$e['amount'], 2) ?> · <?= htmlspecialchars($e['expense_date']) ?></span></div><?php endforeach; ?></div>
<div class="bg-white rounded-xl border p-5"><h2 class="font-semibold mb-3">GST summary &amp; currency converter</h2>
<div class="flex flex-wrap gap-2 text-sm items-center"><span class="text-gray-500">GST this month:</span><span id="gstBox" class="font-semibold">loading…</span></div>
<form id="convForm" class="flex flex-wrap gap-2 text-sm mt-3"><input name="amount" type="number" step="0.01" required placeholder="Amount" class="border rounded-lg px-3 py-2 w-28" aria-label="Amount"><input name="from" required placeholder="From (e.g. USD)" class="border rounded-lg px-3 py-2 w-28" aria-label="From (e.g. USD)"><input name="to" required placeholder="To (e.g. INR)" class="border rounded-lg px-3 py-2 w-28" aria-label="To (e.g. INR)"><button class="bg-brand-600 text-white px-4 py-2 rounded-lg">Convert</button><span id="convOut" class="font-semibold"></span></form>
<p class="text-xs text-gray-400 mt-2">Conversion uses rates you set via the API (action=rate-set). A missing rate is an error, never a silent 1:1. GST here is a summary for filing, not a filing.</p></div>
<div class="bg-white rounded-xl border p-5"><h2 class="font-semibold mb-3">Trial balance</h2>
<?php foreach ($tb as $row): ?><div class="flex justify-between py-1 border-b border-gray-100 text-sm"><span><?= htmlspecialchars($row['code']) ?> <?= htmlspecialchars($row['name']) ?></span><span>Dr <?= number_format($row['debit'], 2) ?> · Cr <?= number_format($row['credit'], 2) ?></span></div><?php endforeach; ?></div>
</div>
<script>
async function post(action, body){ const r = await fetch('/api/v11.php?action='+action, {method:'POST', headers:{'Content-Type':'application/json','X-CSRF-Token':<?= json_encode($csrfToken) ?>}, body: JSON.stringify(body)}); const j = await r.json(); if (j.error) { window.showToast ? showToast(j.error, 'error') : alert(j.error); } else { window.bmReloadWithToast ? bmReloadWithToast('Saved.') : location.reload(); }
document.getElementById('journalForm').onsubmit = e => { e.preventDefault(); const f = new FormData(e.target); const lines = []; [['a1','d1','c1'],['a2','d2','c2']].forEach(([a,d,c]) => { if (f.get(a)) lines.push({account_code: f.get(a), debit: parseFloat(f.get(d)||0), credit: parseFloat(f.get(c)||0)}); }); post('journal-create', {date: new Date().toISOString().slice(0,10), memo: f.get('memo'), lines}); };
fetch('/api/v11.php?action=gst-summary').then(r => r.json()).then(j => { document.getElementById('gstBox').textContent = j.error ? j.error : (j.taxable_value + ' taxable · ' + j.tax + ' tax · ' + j.invoices + ' invoices'); });
document.getElementById('convForm').onsubmit = async e => { e.preventDefault(); const f = new FormData(e.target); const r = await fetch('/api/v11.php?action=convert', {method:'POST', headers:{'Content-Type':'application/json','X-CSRF-Token':<?= json_encode($csrfToken) ?>}, body: JSON.stringify({amount: parseFloat(f.get('amount')), from: f.get('from'), to: f.get('to')})}); const j = await r.json(); document.getElementById('convOut').textContent = j.error ? j.error : j.converted; };
document.getElementById('expenseForm').onsubmit = e => { e.preventDefault(); const f = new FormData(e.target); post('expense-create', {category: f.get('category'), amount: parseFloat(f.get('amount')), vendor: f.get('vendor'), date: f.get('date') || new Date().toISOString().slice(0,10)}); };
</script>
<?php include __DIR__ . '/../templates/layout_end.php'; ?>
