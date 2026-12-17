<?php
/**
 * Experience Studio (v3) — the control room for the new 3D / motion layer
 * and for the deeper v3 modules. Read-only except:
 *  - motion toggle: stored in this browser only (localStorage, js/bookme-3d.js)
 *  - colour preset: stored in this browser only
 *  - waitlist / customer-note forms: posted to api/enhancements.php with CSRF
 */
require_once __DIR__ . "/_init.php";
require_once __DIR__ . "/../includes/bookme-v3.php";

$v3Extras = BookMeV3::dashboardExtras($pdo, (string)$user['id']);
$services = [];
try {
    $s = $pdo->prepare("SELECT id, name, price FROM services WHERE admin_id=? AND is_active=1 ORDER BY name LIMIT 100");
    $s->execute([$user['id']]); $services = $s->fetchAll();
} catch (Throwable) { $services = []; }

$currentView = 'experience'; $pageTitle = 'Experience Studio';
include __DIR__ . '/../templates/layout.php';
?>
<div class="space-y-5 bm3d-scene">
    <span class="bm3d-orb bm3d-orb--a" aria-hidden="true"></span>
    <span class="bm3d-orb bm3d-orb--c" aria-hidden="true"></span>

    <div class="bm3d-hero p-6 sm:p-8 bm3d-reveal" data-tilt>
        <span class="bm3d-ring bm3d-ring--1" aria-hidden="true"></span>
        <span class="bm3d-ring bm3d-ring--2" aria-hidden="true"></span>
        <div class="bm3d-lift relative">
            <span class="bm3d-badge" style="background:rgba(255,255,255,.22);color:#fff;border-color:rgba(255,255,255,.4)">✦ BookMe v3 · 3D Motion System</span>
            <h1 class="text-3xl font-bold mt-3">Experience Studio</h1>
            <p class="opacity-90 mt-2 max-w-2xl">Every card tilts, every number counts up, every page reveals in layers — and one switch turns all motion off without breaking anything. Press <strong>Ctrl / Cmd + K</strong> anywhere in admin to jump between modules.</p>
            <div class="flex flex-wrap gap-3 mt-5">
                <button type="button" class="btn-3d bg-white text-gray-900 px-5 py-3 text-sm" data-bookme-motion-toggle>⏸ Motion: On</button>
                <a href="/admin.php" class="btn-3d bg-white/20 text-white px-5 py-3 text-sm" style="text-decoration:none">Back to Dashboard →</a>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bm3d p-4 bm3d-reveal" data-tilt><p class="text-xs text-gray-500">Waitlist waiting</p><p class="text-2xl font-bold text-rose-600"><span data-count-to="<?= (int)$v3Extras['waitlist'] ?>"><?= (int)$v3Extras['waitlist'] ?></span></p></div>
        <div class="bm3d p-4 bm3d-reveal" data-tilt data-delay="1"><p class="text-xs text-gray-500">Reviews pending approval</p><p class="text-2xl font-bold text-violet-600"><span data-count-to="<?= (int)$v3Extras['pending_reviews'] ?>"><?= (int)$v3Extras['pending_reviews'] ?></span></p></div>
        <div class="bm3d p-4 bm3d-reveal" data-tilt data-delay="2"><p class="text-xs text-gray-500">Average approved rating</p><p class="text-2xl font-bold text-amber-600"><?= $v3Extras['avg_rating'] === null ? '—' : number_format((float)$v3Extras['avg_rating'], 1) . ' ★' ?></p></div>
        <div class="bm3d p-4 bm3d-reveal" data-tilt data-delay="3"><p class="text-xs text-gray-500">Loyalty customers</p><p class="text-2xl font-bold text-emerald-600"><span data-count-to="<?= (int)$v3Extras['loyalty_customers'] ?>"><?= (int)$v3Extras['loyalty_customers'] ?></span></p></div>
    </div>

    <div class="grid md:grid-cols-2 gap-4">
        <div class="bm3d p-5 bm3d-reveal" data-tilt>
            <div class="bm3d-chip mb-3">🎨</div>
            <h2 class="font-bold text-lg">Colour presets — preview live</h2>
            <p class="text-sm text-gray-500 mt-1">Pick a gradient. It applies to 3D buttons, badges and hero blocks in this browser and is remembered here. Your brand colour in Settings still rules the rest of the app.</p>
            <div class="flex flex-wrap gap-2 mt-4" id="bm3d-presets">
                <button type="button" class="btn-3d px-4 py-2 text-sm text-white" data-preset="linear-gradient(135deg,#2563eb 0%,#7c3aed 55%,#ec4899 100%)" style="background:linear-gradient(135deg,#2563eb,#7c3aed,#ec4899)">Indigo → Pink</button>
                <button type="button" class="btn-3d px-4 py-2 text-sm text-white" data-preset="linear-gradient(135deg,#0ea5e9 0%,#10b981 100%)" style="background:linear-gradient(135deg,#0ea5e9,#10b981)">Ocean → Mint</button>
                <button type="button" class="btn-3d px-4 py-2 text-sm text-white" data-preset="linear-gradient(135deg,#f59e0b 0%,#ef4444 100%)" style="background:linear-gradient(135deg,#f59e0b,#ef4444)">Amber → Red</button>
                <button type="button" class="btn-3d px-4 py-2 text-sm text-white" data-preset="linear-gradient(135deg,#0f172a 0%,#334155 100%)" style="background:linear-gradient(135deg,#0f172a,#334155)">Midnight</button>
            </div>
            <p class="text-xs text-gray-400 mt-3">Tip: motion respects your OS “reduce motion” setting automatically.</p>
        </div>

        <div class="bm3d p-5 bm3d-reveal" data-tilt>
            <div class="bm3d-chip mb-3">⏳</div>
            <h2 class="font-bold text-lg">Add someone to a waitlist</h2>
            <p class="text-sm text-gray-500 mt-1">For a full day. One waiting entry per customer / service / day — duplicates are rejected.</p>
            <form id="bm3d-waitlist-form" class="space-y-3 mt-4">
                <select name="service_id" class="bm3d-input w-full border border-gray-300 px-3 py-2" required>
                    <option value="">Choose a service…</option>
                    <?php foreach ($services as $s): ?><option value="<?= htmlspecialchars($s['id']) ?>"><?= htmlspecialchars($s['name']) ?></option><?php endforeach; ?>
                </select>
                <div class="grid grid-cols-2 gap-3">
                    <input type="date" name="preferred_date" class="bm3d-input w-full border border-gray-300 px-3 py-2" required>
                    <input aria-label="Preferred time (optional)" type="text" name="preferred_time" placeholder="Preferred time (optional)" class="bm3d-input w-full border border-gray-300 px-3 py-2">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <input aria-label="Customer name *" type="text" name="customer_name" placeholder="Customer name *" class="bm3d-input w-full border border-gray-300 px-3 py-2" required>
                    <input aria-label="Email *" type="email" name="customer_email" placeholder="Email *" class="bm3d-input w-full border border-gray-300 px-3 py-2" required>
                </div>
                <button type="submit" class="btn-3d w-full text-white py-3 text-sm" style="background:var(--bm3d-grad)">Join waitlist</button>
                <p id="bm3d-waitlist-result" class="text-sm text-gray-500"></p>
            </form>
        </div>
    </div>

    <div class="grid md:grid-cols-2 gap-4">
        <div class="bm3d p-5 bm3d-reveal">
            <h2 class="font-bold text-lg">Waiting list <span class="bm3d-badge">live from API</span></h2>
            <div id="bm3d-waitlist-list" class="text-sm text-gray-500 mt-3">Loading…</div>
        </div>
        <div class="bm3d p-5 bm3d-reveal">
            <h2 class="font-bold text-lg">Reviews awaiting approval <span class="bm3d-badge">nothing auto-publishes</span></h2>
            <div id="bm3d-review-list" class="text-sm text-gray-500 mt-3">Loading…</div>
        </div>
    </div>

    <div class="bm3d p-5 bm3d-reveal">
        <h2 class="font-bold text-lg">What got deeper in v3 — module by module</h2>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3 mt-4 text-sm">
            <div><strong>📅 Bookings</strong><br><span class="text-gray-500">Waitlist, reschedule/cancel with reason history, buffer-aware smart slots (a slot next to an existing booking is ranked “best” so the day stays compact), service add-ons priced at booking time.</span></div>
            <div><strong>🛍️ Shop &amp; POS</strong><br><span class="text-gray-500">Packages — e.g. 5 sessions for one bundle price — with remaining-credit tracking and a package-quote API that shows the saving vs single sessions.</span></div>
            <div><strong>👥 CRM</strong><br><span class="text-gray-500">Per-customer notes (preference / allergy / VIP), loyalty points (1 per ₹/$10), and a note API so staff context survives staff changes.</span></div>
            <div><strong>💳 Finance</strong><br><span class="text-gray-500">Deposit calculator (default 20% of the price) via <code>/api/enhancements.php?action=deposit</code> — ready to wire into checkout without touching billing.</span></div>
            <div><strong>⭐ Marketing</strong><br><span class="text-gray-500">Reviews held as <em>pending</em> until approved, so no unmoderated review ever appears publicly. Average rating counts approved reviews only.</span></div>
            <div><strong>🎬 Every page</strong><br><span class="text-gray-500">3D tilt cards with glare, animated gradient orbs, scroll reveals, counting KPIs, 3D pressable buttons, time-slot depth, and Ctrl/Cmd+K module search. Motion off = still fully usable.</span></div>
        </div>
        <p class="text-xs text-gray-400 mt-4">New API: <code>/api/enhancements.php</code> · New tables: <code>database/schema_v3.sql</code> (additive, auto-created on first use) · Design system: <code>css/bookme-3d.css</code> + <code>js/bookme-3d.js</code> · Full notes: <code>docs/history/UPGRADE_V3.md</code></p>
    </div>
</div>
<script>
(function () {
  var csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  function esc(s) { return String(s ?? '').replace(/[&<>"']/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
  // Presets
  var saved = localStorage.getItem('bookme-preset');
  if (saved) document.documentElement.style.setProperty('--bm3d-grad', saved);
  document.querySelectorAll('#bm3d-presets [data-preset]').forEach(function (b) {
    b.addEventListener('click', function () {
      document.documentElement.style.setProperty('--bm3d-grad', b.dataset.preset);
      localStorage.setItem('bookme-preset', b.dataset.preset);
      if (window.BookMe3D) BookMe3D.toast('Preset applied in this browser.');
    });
  });
  // Live lists
  fetch('/api/enhancements.php?action=waitlist', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
    var el = document.getElementById('bm3d-waitlist-list');
    if (!j.waitlist || !j.waitlist.length) { el.textContent = 'Nobody is waiting right now.'; return; }
    el.innerHTML = j.waitlist.map(function (w) { return '<div class="bm3d-row py-2 border-b border-gray-100">' + esc(w.customer_name) + ' · ' + esc(w.preferred_date) + (w.preferred_time ? ' · ' + esc(w.preferred_time) : '') + '</div>'; }).join('');
  }).catch(function () { document.getElementById('bm3d-waitlist-list').textContent = 'Could not load the waitlist.'; });
  fetch('/api/enhancements.php?action=reviews', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
    var el = document.getElementById('bm3d-review-list');
    if (!j.reviews || !j.reviews.length) { el.textContent = 'No reviews awaiting approval.'; return; }
    el.innerHTML = j.reviews.map(function (r) { return '<div class="bm3d-row py-2 border-b border-gray-100 flex flex-wrap items-center gap-2"><span class="flex-1">' + esc(r.customer_name) + ' · ' + '★'.repeat(r.rating) + (r.comment ? ' — ' + esc(r.comment) : '') + '</span><button type="button" class="btn-3d px-3 py-1 text-xs bg-green-600 text-white" onclick="bm5ModerateReview(\'' + r.id + '\', \'approved\', this)">Approve</button><button type="button" class="btn-3d px-3 py-1 text-xs bg-gray-700 text-white" onclick="bm5ModerateReview(\'' + r.id + '\', \'hidden\', this)">Hide</button></div>'; }).join('');
  }).catch(function () { document.getElementById('bm3d-review-list').textContent = 'Could not load reviews.'; });
  // v5 review moderation (was data-level only — now a real button).
  window.bm5ModerateReview = function (id, status, btn) {
    btn.disabled = true;
    fetch('/api/enhancements.php?action=review-moderate', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify({ action: 'review-moderate', id: id, status: status }) })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (res) {
        if (res.ok) { btn.closest('.bm3d-row').remove(); if (window.BookMe3D) BookMe3D.toast('Review ' + status + '.'); }
        else { btn.disabled = false; window.showToast ? showToast(res.j.error || 'Could not moderate review.', 'error') : alert(res.j.error || 'Could not moderate review.'); }
      });
  };
  // Waitlist form
  var form = document.getElementById('bm3d-waitlist-form');
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var data = Object.fromEntries(new FormData(form).entries()); data.action = 'waitlist';
    fetch('/api/enhancements.php?action=waitlist', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify(data) })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (res) {
        document.getElementById('bm3d-waitlist-result').textContent = res.ok ? 'Added to the waitlist.' : (res.j.error || 'Could not add to the waitlist.');
        if (res.ok && window.BookMe3D) BookMe3D.toast('Added to the waitlist.');
      });
  });
})();
</script>
