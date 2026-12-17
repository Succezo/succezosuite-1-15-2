<?php
/**
 * Integration Hub (v6) — NEW file, additive only.
 * It does not replace the existing Integrations view and does not edit it.
 * Difference: every status here is verified (or honestly labelled
 * configured_unverified), secrets are shown masked only, and every send
 * is an explicit admin action — nothing here runs automatically on a
 * booking, order or payment, so existing flows cannot be damaged by it.
 */
require_once __DIR__ . "/_init.php";
require_once __DIR__ . "/../includes/bookme-v6.php";
BookMeV6::ensureTables($pdo);
$v6 = BookMeV6::listIntegrations($pdo, (string)$user['id']);
$legacy = BookMeV6::legacyIntegrations($pdo, (string)$user['id']);
$providers = BookMeV6::providers();
$currentView = 'integrations_plus'; $pageTitle = 'Integration Hub';
include __DIR__ . '/../templates/layout.php';
?>
<div class="space-y-5">
    <div class="bm3d-hero p-6 bm3d-reveal" data-tilt>
        <div class="bm3d-lift relative">
            <span class="bm3d-badge" style="background:rgba(255,255,255,.22);color:#fff;border-color:rgba(255,255,255,.4)">✦ BookMe v6 · Integration Hub · Additive only</span>
            <h1 class="text-3xl font-bold mt-3">Integration Hub</h1>
            <p class="opacity-90 mt-2 max-w-2xl">Deeper, high-end integrations — without touching your existing code or flows. Nothing here runs automatically: you configure, you test, you press “Sync” for one booking or order at a time. The old Integrations page is untouched and still works exactly as before.</p>
            <p class="opacity-80 text-sm mt-2">⚠️ Honest status: “configured” means a key/URL is saved. “Verified” means a test actually succeeded. The old screen's “Connected” label is not reused here, because it was shown without any verification.</p>
        </div>
    </div>

    <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-4">
        <?php foreach ($providers as $pid => $p): $existing = null; foreach ($v6 as $row) if ($row['provider'] === $pid) $existing = $row; ?>
        <div class="bm3d p-5" data-tilt>
            <div class="flex justify-between items-start"><h2 class="font-bold"><?= htmlspecialchars($p['name']) ?></h2><span class="bm3d-badge"><?= $existing ? htmlspecialchars($existing['status']) : 'not_configured' ?></span></div>
            <p class="text-sm text-gray-500 mt-1"><?= htmlspecialchars($p['can']) ?></p>
            <p class="text-xs text-gray-400 mt-2">Needs: <?= htmlspecialchars($p['needs']) ?></p>
            <?php if ($existing): ?><p class="text-xs text-gray-500 mt-2">Saved: <?= htmlspecialchars(json_encode($existing['config_masked'])) ?></p><?php endif; ?>
            <form class="bm6-form space-y-2 mt-4" data-provider="<?= htmlspecialchars($pid) ?>">
                <?php foreach ($p['fields'] as $f): ?><input type="<?= str_contains($f, 'secret') || str_contains($f, 'token') || str_contains($f, 'sid') ? 'password' : 'text' ?>" name="<?= htmlspecialchars($f) ?>" placeholder="<?= htmlspecialchars($f) ?>" autocomplete="off" class="bm3d-input w-full border border-gray-300 px-3 py-2 text-sm"><?php endforeach; ?>
                <div class="flex gap-2">
                    <button type="submit" class="btn-3d px-4 py-2 text-white text-sm flex-1" style="background:var(--bm3d-grad)">Save</button>
                    <button type="button" class="btn-3d px-4 py-2 bg-gray-900 text-white text-sm" onclick="bm6Test('<?= htmlspecialchars($pid) ?>', this)">Test</button>
                    <?php if ($existing): ?><button type="button" class="btn-3d px-4 py-2 bg-red-600 text-white text-sm" onclick="bm6Disable('<?= htmlspecialchars($pid) ?>', this)">Disable</button><?php endif; ?>
                </div>
                <p class="bm6-result text-xs text-gray-500"></p>
            </form>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="grid md:grid-cols-2 gap-4">
        <div class="bm3d p-5">
            <h2 class="font-bold text-lg">🔄 Explicit sync — one record at a time</h2>
            <p class="text-sm text-gray-500 mt-1">Pick a booking or order and send it to your enabled webhooks + Slack now. This is the only sync v6 does — it never hooks into booking creation, checkout or payments, so it cannot damage those flows.</p>
            <div class="flex gap-2 mt-4">
                <select id="bm6-kind" class="bm3d-input border border-gray-300 px-3 py-2 text-sm"><option value="booking">Booking</option><option value="order">Order</option></select>
                <input aria-label="Record id" id="bm6-id" type="text" placeholder="Record id" class="bm3d-input flex-1 border border-gray-300 px-3 py-2 text-sm">
                <button type="button" class="btn-3d px-4 py-2 text-white text-sm" style="background:var(--bm3d-grad)" onclick="bm6Dispatch()">Sync now</button>
            </div>
            <p id="bm6-dispatch" class="text-sm text-gray-500 mt-2"></p>
            <h3 class="font-semibold mt-5">📅 Calendar links (no OAuth needed)</h3>
            <p class="text-sm text-gray-500">Enter a booking id to get its Google / Outlook “add to calendar” links.</p>
            <div class="flex gap-2 mt-2"><input aria-label="Booking id" id="bm6-booking" type="text" placeholder="Booking id" class="bm3d-input flex-1 border border-gray-300 px-3 py-2 text-sm"><button type="button" class="btn-3d px-4 py-2 bg-gray-900 text-white text-sm" onclick="bm6Calendar()">Get links</button></div>
            <p id="bm6-calendar" class="text-sm text-gray-500 mt-2 break-all"></p>
            <h3 class="font-semibold mt-5">📦 Shipment tracking link</h3>
            <div class="flex gap-2 mt-2"><select id="bm6-courier" class="bm3d-input border border-gray-300 px-3 py-2 text-sm"><option value="shiprocket">Shiprocket</option><option value="delhivery">Delhivery</option><option value="bluedart">Blue Dart</option><option value="indiapost">India Post</option></select><input aria-label="Tracking id" id="bm6-tracking" type="text" placeholder="Tracking id" class="bm3d-input flex-1 border border-gray-300 px-3 py-2 text-sm"><button type="button" class="btn-3d px-4 py-2 bg-gray-900 text-white text-sm" onclick="bm6Tracking()">Get link</button></div>
            <p id="bm6-tracking-out" class="text-sm text-gray-500 mt-2 break-all"></p>
        </div>
        <div class="bm3d p-5">
            <h2 class="font-bold text-lg">🔐 Payment webhook verification</h2>
            <p class="text-sm text-gray-500 mt-1">Paste a webhook payload + signature + secret to check it. The secret is used for this one check only and is <strong>never stored</strong>. The public receiver is <code>/api/v6.php?action=webhook-receive&amp;provider=razorpay|stripe</code> — it verifies, logs, and changes <strong>nothing</strong> else.</p>
            <div class="space-y-2 mt-4">
                <select id="bm6-vp" class="bm3d-input w-full border border-gray-300 px-3 py-2 text-sm"><option value="razorpay">Razorpay</option><option value="stripe">Stripe</option></select>
                <textarea aria-label="Raw webhook payload (JSON)" id="bm6-payload" placeholder="Raw webhook payload (JSON)" class="bm3d-input w-full border border-gray-300 px-3 py-2 text-sm"></textarea>
                <input aria-label="Signature header value" id="bm6-sig" type="text" placeholder="Signature header value" class="bm3d-input w-full border border-gray-300 px-3 py-2 text-sm">
                <input aria-label="Webhook secret (transient, not stored)" id="bm6-secret" type="password" placeholder="Webhook secret (transient, not stored)" autocomplete="off" class="bm3d-input w-full border border-gray-300 px-3 py-2 text-sm">
                <button type="button" class="btn-3d px-4 py-2 text-white text-sm" style="background:var(--bm3d-grad)" onclick="bm6Verify()">Verify signature</button>
                <p id="bm6-verify" class="text-sm text-gray-500"></p>
            </div>
            <h3 class="font-semibold mt-5">📊 Analytics snippet (copy, don't auto-inject)</h3>
            <p class="text-sm text-gray-500">v6 generates the snippet; you paste it where your theme allows. Auto-injecting into v2 pages was deliberately avoided.</p>
            <div class="flex gap-2 mt-2"><select id="bm6-ak" class="bm3d-input border border-gray-300 px-3 py-2 text-sm"><option value="clarity">Clarity</option><option value="ga">Google Analytics</option><option value="meta">Meta Pixel</option></select><input aria-label="Tracking id" id="bm6-aid" type="text" placeholder="Tracking id" class="bm3d-input flex-1 border border-gray-300 px-3 py-2 text-sm"><button type="button" class="btn-3d px-4 py-2 bg-gray-900 text-white text-sm" onclick="bm6Snippet()">Generate</button></div>
            <pre id="bm6-snippet" class="text-xs text-gray-500 mt-2 whitespace-pre-wrap break-all"></pre>
        </div>
    </div>

    <div class="bm3d p-5">
        <h2 class="font-bold text-lg">📅 Live calendar sync (V1.3)</h2>
        <p class="text-sm text-gray-500">Creates a real event in Google Calendar or Microsoft 365 from a booking, using your saved OAuth token (refreshed automatically). No token = an error telling you to connect first — not a fake success.</p>
        <div class="flex gap-2 mt-3"><input aria-label="Booking ID" id="bm13-cal-booking" placeholder="Booking ID" class="border rounded-lg px-3 py-2 text-sm flex-1"><select id="bm13-cal-provider" class="border rounded-lg px-3 py-2 text-sm"><option value="google">Google</option><option value="microsoft">Microsoft 365</option></select><button type="button" class="bg-brand-600 text-white px-4 py-2 rounded-lg text-sm" onclick="bm13Cal()">Sync now</button></div><p id="bm13-cal-out" class="text-xs text-gray-500 mt-2"></p>
        <script>async function bm13Cal(){const id=document.getElementById('bm13-cal-booking').value.trim(),prov=document.getElementById('bm13-cal-provider').value,out=document.getElementById('bm13-cal-out');if(!id){out.textContent='Enter a booking ID first.';return;}out.textContent='Syncing…';const csrf=document.querySelector('meta[name="csrf-token"]')?.content||'';const r=await fetch('/api/v13.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify({action:'calendar-sync',provider:prov,booking_id:id})});const j=await r.json();out.textContent=j.ok?('Created event '+(j.event_id||'')):('Failed: '+(j.error||'unknown'));}
        async function bm13Apply(id){const csrf=document.querySelector('meta[name="csrf-token"]')?.content||'';const r=await fetch('/api/v13.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify({action:'webhook-apply',delivery_id:id})});const j=await r.json();if (j.ok) { window.bmReloadWithToast ? bmReloadWithToast('Applied to order '+j.order_id+' ('+j.amount+')') : location.reload(); } else { window.showToast ? showToast('Not applied: '+j.error, 'error') : alert('Not applied: '+j.error); }}</script>
    </div>
    <div class="bm3d p-5">
        <h2 class="font-bold text-lg">💳 Verified payment webhooks — approve to apply (V1.3)</h2>
        <p class="text-sm text-gray-500">Verified events are still logged only by default. An admin may explicitly apply one: it succeeds <strong>only</strong> if the payload identifies an order for this business, the order is not already paid, and the amount matches the order total. A second approval of the same event does nothing (atomic claim).</p>
        <div id="bm13-deliveries" class="text-sm mt-3">Loading…</div>
        <script>fetch('/api/v13.php?action=deliveries',{credentials:'same-origin'}).then(r=>r.json()).then(j=>{const el=document.getElementById('bm13-deliveries');if(!j.deliveries||!j.deliveries.length){el.textContent='No verified payment events yet.';return;}el.innerHTML=j.deliveries.map(d=>'<div class="flex justify-between py-2 border-b border-gray-100"><span>'+d.provider+' · '+d.event_type+' · '+d.status+' · '+d.created_at+'</span>'+(d.status==='received_verified'?'<button type="button" class="text-blue-600" onclick="bm13Apply(\''+d.id+'\')">Apply →</button>':'<span class="text-gray-400">applied</span>')+'</div>').join('');});</script>
    </div>
    <div class="bm3d p-5">
        <h2 class="font-bold text-lg">🔑 Connect Google / Microsoft (OAuth)</h2>
        <p class="text-sm text-gray-500">API calendar sync needs a real OAuth token — a client id/secret in Settings is not a token. Start the existing OAuth flow here (these are the app's own auth endpoints, unchanged by v6):</p>
        <p class="text-sm mt-2"><a href="/api/google/auth.php" class="text-blue-600">Connect Google →</a> · <a href="/api/microsoft/auth.php" class="text-blue-600">Connect Microsoft 365 →</a> · <a href="/api/v6.php?action=readiness" class="text-blue-600">Check readiness →</a></p>
        <p class="text-xs text-gray-400 mt-2">If the OAuth flow is not configured (no client id/secret in Settings), those links will fail with a configuration error — that is the readiness check telling you what to set first.</p>
    </div>
    <div class="bm3d p-5">
        <h2 class="font-bold text-lg">Legacy integrations (read-only report)</h2>
        <p class="text-sm text-gray-500">These rows come from the existing <code>integrations</code> table. v6 reports them; it does not verify, enable, disable or edit them. Note: the old screen stored api keys in plain text and labelled them “encrypted” — v6 does not repeat that claim.</p>
        <?php if (!$legacy): ?><p class="text-sm text-gray-400 mt-3">No legacy integrations configured.</p><?php else: foreach ($legacy as $l): ?><div class="flex justify-between py-2 border-b border-gray-100 text-sm"><span><?= htmlspecialchars($l['provider']) ?> (<?= htmlspecialchars($l['type']) ?>)</span><span><?= htmlspecialchars($l['v6_status']) ?> · last sync: <?= htmlspecialchars($l['last_sync'] ?? 'Never') ?></span></div><?php endforeach; endif; ?>
        <p class="text-sm mt-3"><a href="/api/v6.php?action=deliveries" class="text-blue-600">View v6 delivery log (JSON) →</a> · <a href="/api/v6.php?action=readiness" class="text-blue-600">Calendar readiness →</a></p>
    </div>
</div>
<script>
function bm6Csrf(){ return document.querySelector('meta[name="csrf-token"]')?.content || ''; }
async function bm6Post(action, data){
    const r = await fetch('/api/v6.php?action='+action, {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/json','X-CSRF-Token':bm6Csrf()}, body: JSON.stringify(Object.assign({action}, data))});
    return r.json().then(j=>({ok:r.ok, j}));
}
document.querySelectorAll('.bm6-form').forEach(function(f){
    f.addEventListener('submit', async function(e){
        e.preventDefault();
        const config = Object.fromEntries(new FormData(f).entries());
        const res = await bm6Post('integration-save', {provider: f.dataset.provider, config});
        f.querySelector('.bm6-result').textContent = res.ok ? ('Saved — status: '+res.j.status) : (res.j.error || 'Could not save.');
    });
});
async function bm6Test(provider, btn){
    btn.disabled = true;
    const res = await bm6Post('integration-test', {provider});
    const el = btn.closest('form').querySelector('.bm6-result');
    el.textContent = res.ok ? ('Test: '+JSON.stringify(res.j)) : (res.j.error || 'Test failed.');
    btn.disabled = false;
}
async function bm6Disable(provider, btn){
    const res = await bm6Post('integration-disable', {provider});
    btn.closest('form').querySelector('.bm6-result').textContent = res.ok ? 'Disabled.' : (res.j.error || 'Could not disable.');
}
async function bm6Dispatch(){
    const res = await bm6Post('dispatch', {kind: document.getElementById('bm6-kind').value, id: document.getElementById('bm6-id').value.trim()});
    document.getElementById('bm6-dispatch').textContent = res.ok ? JSON.stringify(res.j) : (res.j.error || 'Dispatch failed.');
}
async function bm6Calendar(){
    const id = document.getElementById('bm6-booking').value.trim();
    const r = await fetch('/api/v6.php?action=calendar&booking_id='+encodeURIComponent(id), {credentials:'same-origin'});
    const j = await r.json();
    document.getElementById('bm6-calendar').innerHTML = j.google ? ('<a href="'+j.google+'" target="_blank" rel="noopener" class="text-blue-600">Google Calendar →</a> · <a href="'+j.outlook+'" target="_blank" rel="noopener" class="text-blue-600">Outlook →</a>') : (j.error || 'Not found.');
}
async function bm6Tracking(){
    const res = await bm6Post('tracking-link', {courier: document.getElementById('bm6-courier').value, tracking_id: document.getElementById('bm6-tracking').value.trim()});
    document.getElementById('bm6-tracking-out').innerHTML = res.j.url ? ('<a href="'+res.j.url+'" target="_blank" rel="noopener" class="text-blue-600">'+res.j.url+'</a>') : 'No public tracking URL for this courier.';
}
async function bm6Verify(){
    const res = await bm6Post('verification-check', {provider: document.getElementById('bm6-vp').value, payload: document.getElementById('bm6-payload').value, signature: document.getElementById('bm6-sig').value, secret: document.getElementById('bm6-secret').value});
    document.getElementById('bm6-verify').textContent = res.ok ? ('Verified: '+(res.j.verified ? 'YES' : 'NO')) : (res.j.error || 'Check failed.');
    document.getElementById('bm6-secret').value = '';
}
async function bm6Snippet(){
    const res = await bm6Post('analytics-snippet', {kind: document.getElementById('bm6-ak').value, id: document.getElementById('bm6-aid').value.trim()});
    document.getElementById('bm6-snippet').textContent = res.j.snippet || '';
}
</script>
<?php include __DIR__ . '/../templates/layout_end.php'; ?>
