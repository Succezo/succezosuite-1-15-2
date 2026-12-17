<?php
/**
 * Growth & Automation Hub (v4) — one place to run the new deeper features.
 * Everything here is a real action against api/v4.php (admin + CSRF), not a
 * demo: recurring series, check-in codes, gift cards, referrals, leave,
 * stock batches, instalment plans, webhook signing, and the rule-based
 * "next best actions" list. Pure calculators (RFM, lead score, funnel,
 * UTM, instalments) are also callable from this page via the same API.
 */
require_once __DIR__ . "/_init.php";
require_once __DIR__ . "/../includes/bookme-v4.php";

$services = [];
try { $s = $pdo->prepare("SELECT id, name FROM services WHERE admin_id=? AND is_active=1 ORDER BY name LIMIT 100"); $s->execute([$user['id']]); $services = $s->fetchAll(); } catch (Throwable) {}
$staff = [];
try { $s = $pdo->prepare("SELECT id, name FROM staff WHERE admin_id=? AND is_active=1 ORDER BY name LIMIT 100"); $s->execute([$user['id']]); $staff = $s->fetchAll(); } catch (Throwable) {}
$bookings = [];
try { $s = $pdo->prepare("SELECT id, visitor_name, date, time_slot FROM bookings WHERE admin_id=? AND status='confirmed' ORDER BY date DESC LIMIT 20"); $s->execute([$user['id']]); $bookings = $s->fetchAll(); } catch (Throwable) {}

$currentView = 'growth'; $pageTitle = 'Growth Hub';
include __DIR__ . '/../templates/layout.php';
?>
<div class="space-y-5 bm3d-scene">
    <span class="bm3d-orb bm3d-orb--a" aria-hidden="true"></span>
    <div class="bm3d-hero p-6 sm:p-8 bm3d-reveal" data-tilt>
        <span class="bm3d-ring bm3d-ring--1" aria-hidden="true"></span>
        <div class="bm3d-lift relative">
            <span class="bm3d-badge" style="background:rgba(255,255,255,.22);color:#fff;border-color:rgba(255,255,255,.4)">✦ BookMe v4 · Growth &amp; Automation Hub</span>
            <h1 class="text-3xl font-bold mt-3">Growth Hub</h1>
            <p class="opacity-90 mt-2 max-w-2xl">Deeper tools for every module, in one place. “Next best actions” are rule-based — each one tells you why it was suggested, so nothing is a black box. Dark theme is already in the topbar (the existing appearance switch); this page also works as an installable app on phones — see <code>manifest.webmanifest</code> + <code>sw.js</code>.</p>
        </div>
    </div>

    <div class="bm3d p-5 bm3d-reveal">
        <h2 class="font-bold text-lg">Next best actions <span class="bm3d-badge">rule-based, live</span></h2>
        <div id="bm4-actions" class="text-sm text-gray-500 mt-3">Loading…</div>
    </div>
    <div class="grid md:grid-cols-2 gap-4">
        <div class="bm3d p-5 bm3d-reveal" data-tilt>
            <h2 class="font-bold text-lg">🧪 A/B winner <span class="bm3d-badge">v5</span></h2>
            <p class="text-sm text-gray-500 mt-1">Variants stored views/conversions in v4 but never picked a winner. Now: highest conversion rate wins, and a variant needs at least 30 views — so a 1/1 fluke cannot win. The winner becomes the only active variant.</p>
            <div class="flex gap-2 mt-4"><input aria-label="Landing page id" id="bm5-page-id" type="text" placeholder="Landing page id" class="bm3d-input flex-1 border border-gray-300 px-3 py-2 text-sm"><button type="button" class="btn-3d px-4 py-2 bg-gray-900 text-white text-sm" onclick="bm5LoadVariants()">Load variants</button></div>
            <div id="bm5-variants" class="text-sm text-gray-500 mt-3"></div>
            <button type="button" class="btn-3d px-4 py-2 mt-2 text-white text-sm" style="background:var(--bm3d-grad)" onclick="bm5PickWinner()">Pick winner</button>
            <p id="bm5-winner" class="text-sm text-gray-500 mt-2"></p>
        </div>
        <div class="bm3d p-5 bm3d-reveal" data-tilt>
            <h2 class="font-bold text-lg">💬 WhatsApp queue <span class="bm3d-badge">v5</span></h2>
            <p class="text-sm text-gray-500 mt-1">The v4 queue was write-only. This runs it through your configured WhatsApp provider (UltraMsg / Meta / Twilio, from the existing WhatsApp class). With no provider configured it sends nothing and reports “not configured” instead of failing messages.</p>
            <button type="button" class="btn-3d px-4 py-2 mt-4 bg-gray-900 text-white text-sm" onclick="bm5WaQueue()">Show queue</button>
            <button type="button" class="btn-3d px-4 py-2 mt-4 text-white text-sm" style="background:var(--bm3d-grad)" onclick="bm5WaProcess()">Send queued now</button>
            <div id="bm5-wa" class="text-sm text-gray-500 mt-3"></div>
        </div>
    </div>
    <script>
    function bm5Csrf(){ return document.querySelector('meta[name="csrf-token"]')?.content || ''; }
    function bm5LoadVariants(){
        var page=document.getElementById('bm5-page-id').value.trim();
        fetch('/api/v5.php?action=variants&page_id='+encodeURIComponent(page),{credentials:'same-origin'}).then(r=>r.json()).then(j=>{
            var el=document.getElementById('bm5-variants');
            if(!j.variants||!j.variants.length){el.textContent='No variants for this page.';return;}
            el.innerHTML=j.variants.map(v=>'<div class="py-1 border-b border-gray-100">'+v.name+' · '+v.views+' views · '+v.conversions+' conversions · '+v.conversion_rate+'% · '+(v.is_active?'active':'inactive')+'</div>').join('');
        });
    }
    function bm5PickWinner(){
        var page=document.getElementById('bm5-page-id').value.trim();
        fetch('/api/v5.php?action=variant-winner',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':bm5Csrf()},body:JSON.stringify({action:'variant-winner',page_id:page})}).then(r=>r.json().then(j=>({ok:r.ok,j:j}))).then(res=>{
            document.getElementById('bm5-winner').textContent=res.ok?('Winner: '+res.j.name+' ('+res.j.conversion_rate+'%)'):(''+(res.j.error||'Could not pick a winner.'));
            if(res.ok) bm5LoadVariants();
        });
    }
    function bm5WaQueue(){
        fetch('/api/v5.php?action=wa-queue',{credentials:'same-origin'}).then(r=>r.json()).then(j=>{
            var el=document.getElementById('bm5-wa');
            if(!j.queue||!j.queue.length){el.textContent='Queue is empty.';return;}
            el.innerHTML=j.queue.map(q=>'<div class="py-1 border-b border-gray-100">'+q.phone+' · '+q.template_name+' · '+q.status+' · '+q.attempts+' attempts</div>').join('');
        });
    }
    function bm5WaProcess(){
        fetch('/api/v5.php?action=wa-process',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':bm5Csrf()},body:JSON.stringify({action:'wa-process'})}).then(r=>r.json()).then(j=>{
            document.getElementById('bm5-wa').textContent='Sent: '+j.sent+' · Failed: '+j.failed+' · Not configured: '+j.not_configured;
        });
    }
    </script>

    <div class="grid md:grid-cols-2 gap-4">
        <div class="bm3d p-5 bm3d-reveal" data-tilt>
            <h2 class="font-bold text-lg">🔁 Recurring series</h2>
            <p class="text-sm text-gray-500 mt-1">Daily / weekly / monthly, up to 52 occurrences. Dates are calculated server-side and stored as a series.</p>
            <form class="bm4-form space-y-3 mt-4" data-api-action="series">
                <select name="service_id" class="bm3d-input w-full border border-gray-300 px-3 py-2" required><option value="">Service…</option><?php foreach ($services as $s): ?><option value="<?= htmlspecialchars($s['id']) ?>"><?= htmlspecialchars($s['name']) ?></option><?php endforeach; ?></select>
                <div class="grid grid-cols-2 gap-3">
                    <input type="date" name="start_date" class="bm3d-input w-full border border-gray-300 px-3 py-2" required>
                    <select name="frequency" class="bm3d-input w-full border border-gray-300 px-3 py-2"><option value="weekly">Weekly</option><option value="daily">Daily</option><option value="monthly">Monthly</option></select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <input type="number" name="occurrences" min="1" max="52" value="4" class="bm3d-input w-full border border-gray-300 px-3 py-2" required>
                    <input aria-label="Time, e.g. 10:00" type="text" name="time_slot" placeholder="Time, e.g. 10:00" class="bm3d-input w-full border border-gray-300 px-3 py-2" required>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <input aria-label="Customer name *" type="text" name="customer_name" placeholder="Customer name *" class="bm3d-input w-full border border-gray-300 px-3 py-2" required>
                    <input aria-label="Email *" type="email" name="customer_email" placeholder="Email *" class="bm3d-input w-full border border-gray-300 px-3 py-2" required>
                </div>
                <button type="submit" class="btn-3d w-full text-white py-3 text-sm" style="background:var(--bm3d-grad)">Create series</button>
                <p class="bm4-result text-sm text-gray-500"></p>
            </form>
        </div>

        <div class="bm3d p-5 bm3d-reveal" data-tilt>
            <h2 class="font-bold text-lg">🎫 Gift card &amp; referral</h2>
            <p class="text-sm text-gray-500 mt-1">Gift cards are redeemed against real balances (never below zero, expiry honoured). Referral codes are readable and unique per admin.</p>
            <form class="bm4-form space-y-3 mt-4" data-api-action="gift-card">
                <div class="grid grid-cols-2 gap-3">
                    <input aria-label="Gift card amount *" type="number" step="0.01" min="0" name="amount" placeholder="Gift card amount *" class="bm3d-input w-full border border-gray-300 px-3 py-2" required>
                    <input type="date" name="expires_at" class="bm3d-input w-full border border-gray-300 px-3 py-2">
                </div>
                <button type="submit" class="btn-3d w-full text-white py-3 text-sm" style="background:var(--bm3d-grad)">Create gift card</button>
                <p class="bm4-result text-sm text-gray-500"></p>
            </form>
            <form class="bm4-form space-y-3 mt-4" data-api-action="referral">
                <input aria-label="Referrer email *" type="email" name="referrer_email" placeholder="Referrer email *" class="bm3d-input w-full border border-gray-300 px-3 py-2" required>
                <button type="submit" class="btn-3d w-full bg-gray-900 text-white py-3 text-sm">Generate referral code</button>
                <p class="bm4-result text-sm text-gray-500"></p>
            </form>
            <form class="bm4-form space-y-3 mt-4" data-api-action="gift-redeem">
                <div class="grid grid-cols-2 gap-3">
                    <input aria-label="Gift card code *" type="text" name="code" placeholder="Gift card code *" class="bm3d-input w-full border border-gray-300 px-3 py-2" required>
                    <input aria-label="Amount to redeem *" type="number" step="0.01" min="0" name="amount" placeholder="Amount to redeem *" class="bm3d-input w-full border border-gray-300 px-3 py-2" required>
                </div>
                <button type="submit" class="btn-3d w-full bg-emerald-600 text-white py-3 text-sm">Redeem gift card</button>
                <p class="bm4-result text-sm text-gray-500"></p>
            </form>
        </div>
    </div>

    <div class="grid md:grid-cols-2 gap-4">
        <div class="bm3d p-5 bm3d-reveal" data-tilt>
            <h2 class="font-bold text-lg">✅ Booking check-in</h2>
            <p class="text-sm text-gray-500 mt-1">One 6-character code per booking (no confusing 0/O/1/I). Checking in twice returns the same code.</p>
            <form class="bm4-form space-y-3 mt-4" data-api-action="checkin">
                <select name="booking_id" class="bm3d-input w-full border border-gray-300 px-3 py-2" required><option value="">Confirmed booking…</option><?php foreach ($bookings as $b): ?><option value="<?= htmlspecialchars($b['id']) ?>"><?= htmlspecialchars($b['visitor_name']) ?> · <?= htmlspecialchars($b['date']) ?> <?= htmlspecialchars($b['time_slot']) ?></option><?php endforeach; ?></select>
                <button type="submit" class="btn-3d w-full text-white py-3 text-sm" style="background:var(--bm3d-grad)">Check in &amp; show code</button>
                <p class="bm4-result text-sm text-gray-500"></p>
            </form>
            <h3 class="font-semibold mt-6 mb-2">📅 Add a booking to any calendar</h3>
            <p class="text-sm text-gray-500">Use <code>/api/v4.php?action=ics&amp;booking_id=…</code> (admin session) to download a standard .ics file — no vendor lock-in, works with Google, Outlook and Apple Calendar.</p>
        </div>

        <div class="bm3d p-5 bm3d-reveal" data-tilt>
            <h2 class="font-bold text-lg">🧮 Instant calculators</h2>
            <p class="text-sm text-gray-500 mt-1">Pure, tested calculations — no data is written. Try them; the same endpoints are in <code>api/v4.php</code> for your own pages.</p>
            <div class="space-y-3 mt-4 text-sm">
                <div class="flex gap-2"><input id="bm4-rfm-days" type="number" value="12" class="bm3d-input w-20 border border-gray-300 px-2 py-2" aria-label="Recency days"><input id="bm4-rfm-freq" type="number" value="6" class="bm3d-input w-20 border border-gray-300 px-2 py-2" aria-label="Frequency"><input id="bm4-rfm-money" type="number" value="8200" class="bm3d-input w-24 border border-gray-300 px-2 py-2" aria-label="Monetary"><button type="button" class="btn-3d px-3 py-2 bg-gray-900 text-white" onclick="bm4Calc('rfm')">RFM segment</button><span id="bm4-rfm-out" class="font-semibold"></span></div>
                <div class="flex gap-2"><input id="bm4-lead-source" type="text" value="referral" class="bm3d-input w-28 border border-gray-300 px-2 py-2" aria-label="Lead source"><input id="bm4-lead-inter" type="number" value="3" class="bm3d-input w-20 border border-gray-300 px-2 py-2" aria-label="Interactions"><input id="bm4-lead-budget" type="number" value="6000" class="bm3d-input w-24 border border-gray-300 px-2 py-2" aria-label="Budget"><button type="button" class="btn-3d px-3 py-2 bg-gray-900 text-white" onclick="bm4Calc('lead')">Lead score</button><span id="bm4-lead-out" class="font-semibold"></span></div>
                <div class="flex gap-2"><input id="bm4-utm-base" type="text" value="https://example.com/book" class="bm3d-input flex-1 border border-gray-300 px-2 py-2" aria-label="Base URL"><button type="button" class="btn-3d px-3 py-2 bg-gray-900 text-white" onclick="bm4Calc('utm')">UTM link</button><span id="bm4-utm-out" class="font-semibold break-all"></span></div>
            </div>
            <h3 class="font-semibold mt-6 mb-2">🔗 Webhook signature checker</h3>
            <p class="text-sm text-gray-500">Paste a secret + payload to see the HMAC-SHA256 signature a receiver should verify. Nothing is stored.</p>
            <div class="flex gap-2 mt-2"><input aria-label="Secret" id="bm4-wh-secret" type="text" placeholder="Secret" class="bm3d-input flex-1 border border-gray-300 px-2 py-2"><button type="button" class="btn-3d px-3 py-2 bg-gray-900 text-white" onclick="bm4Calc('webhook')">Sign</button></div>
            <p id="bm4-wh-out" class="text-xs text-gray-500 mt-2 break-all"></p>
        </div>
    </div>

    <div class="bm3d p-5 bm3d-reveal">
        <h2 class="font-bold text-lg">What v4 adds, module by module</h2>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3 mt-4 text-sm">
            <div><strong>📅 Bookings</strong><br><span class="text-gray-500">Recurring series (daily/weekly/monthly), group capacity (seats remaining), cancellation policy (free window + fee), check-in codes, .ics calendar export.</span></div>
            <div><strong>🎨 Landing pages</strong><br><span class="text-gray-500">SEO score with fixable issues, A/B variants (weighted, same visitor always sees the same variant), page version snapshots, scheduled-publish-ready data model.</span></div>
            <div><strong>💬 Chat &amp; WhatsApp</strong><br><span class="text-gray-500">Keyword routing (billing/bookings/sales/support), CSAT ratings, WhatsApp template validation ({{1}}, {{2}}… in order) + a send queue with retry status.</span></div>
            <div><strong>📹 Meetings</strong><br><span class="text-gray-500">Join window (15 min before to 15 min after end) and timezone conversion, so a meeting link can't be opened days early or late.</span></div>
            <div><strong>🛍️ Shop &amp; POS</strong><br><span class="text-gray-500">Gift cards with real balances + expiry, bundle pricing, variant price deltas, split payments that must sum exactly, loyalty redemption, held carts, cash-drawer model.</span></div>
            <div><strong>👥 CRM &amp; Finance</strong><br><span class="text-gray-500">RFM segments, lead scores, equal instalments that sum exactly, overdue aging buckets, dunning stages, referral codes, abandoned-cart records.</span></div>
            <div><strong>👔 Team &amp; HR</strong><br><span class="text-gray-500">Leave requests with inclusive day counts, shift-overlap detection, daily/weekly overtime calculation.</span></div>
            <div><strong>📣 Marketing</strong><br><span class="text-gray-500">UTM builder, funnel conversion rates (visit → lead → booking → completed), plus the v3 review/coupon system it builds on.</span></div>
            <div><strong>📦 Inventory</strong><br><span class="text-gray-500">Expiry batches with FEFO picking (earliest-expiring first) and days-of-stock-left forecasts, on top of the existing movements/purchases.</span></div>
            <div><strong>🔌 Integrations &amp; Reports</strong><br><span class="text-gray-500">HMAC webhook signing + retry backoff ladder + delivery log, moving averages, growth %, CSV escaping, in-app notifications and a v4 audit trail.</span></div>
            <div><strong>📱 Modern</strong><br><span class="text-gray-500">Installable PWA (manifest + service worker that caches static assets only — bookings/APIs are never cached), 3D flip cards and progress rings, and the existing dark theme + motion toggle.</span></div>
            <div><strong>🧭 Smart, honestly</strong><br><span class="text-gray-500">“Next best actions” are rules over real counts, each with its reason — not a black-box AI claim.</span></div>
        </div>
        <p class="text-xs text-gray-400 mt-4">New API: <code>api/v4.php</code> · Logic: <code>includes/bookme-v4.php</code> · Tables: <code>database/schema_v4.sql</code> (17 tables, additive) · Docs: <code>docs/history/UPGRADE_V4.md</code></p>
    </div>
</div>
<script>
(function () {
  var csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  function esc(s) { return String(s ?? '').replace(/[&<>"']/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
  fetch('/api/v4.php?action=next-actions', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
    var el = document.getElementById('bm4-actions');
    if (!j.actions || !j.actions.length) { el.textContent = 'All caught up.'; return; }
    el.innerHTML = j.actions.map(function (a) { return '<div class="bm3d-row py-2 border-b border-gray-100"><strong>' + esc(a.title) + '</strong> <span class="bm3d-badge">' + esc(a.priority) + '</span><br><span class="text-gray-500">' + esc(a.why) + '</span> <a href="' + esc(a.link) + '">Open →</a></div>'; }).join('');
  }).catch(function () { document.getElementById('bm4-actions').textContent = 'Could not load actions.'; });
  document.querySelectorAll('.bm4-form').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var data = Object.fromEntries(new FormData(form).entries());
      var action = form.dataset.apiAction;
      fetch('/api/v4.php?action=' + encodeURIComponent(action), { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify(data) })
        .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
        .then(function (res) {
          var out = form.querySelector('.bm4-result');
          out.textContent = res.ok ? JSON.stringify(res.j) : (res.j.error || 'Request failed.');
          if (res.ok && window.BookMe3D) BookMe3D.toast('Done.');
        });
    });
  });
  window.bm4Calc = function (kind) {
    if (kind === 'rfm') {
      fetch('/api/v4.php?action=rfm&recency=' + document.getElementById('bm4-rfm-days').value + '&frequency=' + document.getElementById('bm4-rfm-freq').value + '&monetary=' + document.getElementById('bm4-rfm-money').value)
        .then(function (r) { return r.json(); }).then(function (j) { document.getElementById('bm4-rfm-out').textContent = j.segment; });
    } else if (kind === 'lead') {
      fetch('/api/v4.php?action=lead-score&source=' + encodeURIComponent(document.getElementById('bm4-lead-source').value) + '&interactions=' + document.getElementById('bm4-lead-inter').value + '&budget=' + document.getElementById('bm4-lead-budget').value)
        .then(function (r) { return r.json(); }).then(function (j) { document.getElementById('bm4-lead-out').textContent = j.score + '/100'; });
    } else if (kind === 'utm') {
      fetch('/api/v4.php?action=utm&base=' + encodeURIComponent(document.getElementById('bm4-utm-base').value) + '&source=whatsapp&medium=social&campaign=launch')
        .then(function (r) { return r.json(); }).then(function (j) { document.getElementById('bm4-utm-out').textContent = j.url; });
    } else if (kind === 'webhook') {
      fetch('/api/v4.php?action=webhook-sign', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify({ secret: document.getElementById('bm4-wh-secret').value, payload: '{"event":"booking.created"}' }) })
        .then(function (r) { return r.json(); }).then(function (j) { document.getElementById('bm4-wh-out').textContent = j.signature + ' · next retry after ' + j.next_retry_seconds + 's'; });
    }
  };
})();
</script>
