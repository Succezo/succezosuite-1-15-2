/* ==========================================================================
   BookMe v3 — 3D motion + practical UX, vanilla JS, no dependencies.
   Safe by design: every feature checks for its elements first, never throws
   on pages that don't have them, and never replaces existing handlers.
   Existing booking/chat handlers keep working — this only adds classes,
   tilt, reveal, counters, toasts and the Ctrl/Cmd+K palette.
   ========================================================================== */
(function () {
  'use strict';
  var prefersReduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var motionOff = prefersReduced || localStorage.getItem('bookme-motion') === 'off';
  if (motionOff) document.body.classList.add('bookme-motion-off');
  document.body.classList.add('bookme-3d');

  function toast(msg) {
    var t = document.querySelector('.bm3d-toast');
    if (!t) { t = document.createElement('div'); t.className = 'bm3d-toast'; t.setAttribute('role', 'status'); document.body.appendChild(t); }
    t.textContent = msg; t.classList.add('is-show');
    clearTimeout(t._timer); t._timer = setTimeout(function () { t.classList.remove('is-show'); }, 3400);
  }
  window.BookMe3D = window.BookMe3D || {};
  window.BookMe3D.toast = toast;

  /* ---- Motion toggle (also rendered by the Experience Studio view) ---- */
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-bookme-motion-toggle]');
    if (!btn) return;
    motionOff = !motionOff;
    localStorage.setItem('bookme-motion', motionOff ? 'off' : 'on');
    document.body.classList.toggle('bookme-motion-off', motionOff);
    btn.textContent = motionOff ? '▶ Motion: Off' : '⏸ Motion: On';
    toast(motionOff ? 'Motion and 3D tilt paused. Content stays fully usable.' : 'Motion and 3D tilt resumed.');
  });

  /* ---- Scroll reveal (IntersectionObserver; fallback = show all) ---- */
  var revealEls = document.querySelectorAll('.bm3d-reveal, .bm3d, .card-3d, .bm3d-card');
  if (!motionOff && 'IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (en.isIntersecting) { en.target.classList.add('is-visible'); io.unobserve(en.target); }
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -6% 0px' });
    revealEls.forEach(function (el) {
      if (!el.classList.contains('bm3d-reveal')) el.classList.add('bm3d-reveal');
      io.observe(el);
    });
  } else {
    revealEls.forEach(function (el) { el.classList.add('is-visible'); });
  }

  /* ---- Animated counters: <span data-count-to="1280" data-count-prefix="₹"> -- */
  function animateCount(el) {
    var target = parseFloat(el.getAttribute('data-count-to') || '0');
    var prefix = el.getAttribute('data-count-prefix') || '';
    var suffix = el.getAttribute('data-count-suffix') || '';
    if (motionOff || !target) { el.textContent = prefix + target.toLocaleString('en-IN') + suffix; return; }
    var start = null, dur = 1100;
    function step(ts) {
      if (!start) start = ts;
      var p = Math.min(1, (ts - start) / dur);
      var eased = 1 - Math.pow(1 - p, 3);
      el.textContent = prefix + Math.round(target * eased).toLocaleString('en-IN') + suffix;
      if (p < 1) requestAnimationFrame(step);
    }
    requestAnimationFrame(step);
  }
  var counters = document.querySelectorAll('[data-count-to]');
  if ('IntersectionObserver' in window) {
    var cio = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) { if (en.isIntersecting) { animateCount(en.target); cio.unobserve(en.target); } });
    }, { threshold: 0.4 });
    counters.forEach(function (el) { cio.observe(el); });
  } else { counters.forEach(animateCount); }

  /* ---- 3D pointer tilt: [data-tilt] (desktop pointers only) ---- */
  var finePointer = window.matchMedia('(pointer: fine)').matches;
  if (finePointer && !motionOff) {
    document.querySelectorAll('[data-tilt]').forEach(function (card) {
      if (!card.querySelector('.bm3d-glare')) { var g = document.createElement('span'); g.className = 'bm3d-glare'; g.setAttribute('aria-hidden', 'true'); card.appendChild(g); }
      var max = parseFloat(card.getAttribute('data-tilt-max') || '9');
      card.addEventListener('pointermove', function (e) {
        var r = card.getBoundingClientRect();
        var x = (e.clientX - r.left) / r.width, y = (e.clientY - r.top) / r.height;
        card.style.setProperty('--bm3d-ry', ((x - 0.5) * 2 * max).toFixed(2) + 'deg');
        card.style.setProperty('--bm3d-rx', ((0.5 - y) * 2 * max).toFixed(2) + 'deg');
        card.style.setProperty('--bm3d-gx', (x * 100) + '%');
        card.style.setProperty('--bm3d-gy', (y * 100) + '%');
      });
      card.addEventListener('pointerleave', function () {
        card.style.setProperty('--bm3d-rx', '0deg'); card.style.setProperty('--bm3d-ry', '0deg');
      });
    });
  }

  /* ---- Ambient orb parallax (rAF-throttled, desktop only) ---- */
  var orbs = document.querySelectorAll('.bm3d-orb');
  if (orbs.length && finePointer && !motionOff) {
    var ticking = false, mx = 0, my = 0;
    document.addEventListener('pointermove', function (e) {
      mx = (e.clientX / window.innerWidth - 0.5); my = (e.clientY / window.innerHeight - 0.5);
      if (ticking) return; ticking = true;
      requestAnimationFrame(function () {
        orbs.forEach(function (orb, i) {
          var depth = (i + 1) * 14;
          orb.style.translate = (mx * depth) + 'px ' + (my * depth) + 'px';
        });
        ticking = false;
      });
    }, { passive: true });
  }

  /* ---- Booking form: visual step progress (never blocks submit) ---- */
  var bookingForm = document.getElementById('booking-form');
  if (bookingForm && !document.querySelector('.bm3d-steps')) {
    var steps = document.createElement('div');
    steps.className = 'bm3d-steps'; steps.style.marginBottom = '18px';
    steps.innerHTML = '<span class="bm3d-step is-active" data-step="1">1 · Service</span><span class="bm3d-step" data-step="2">2 · Date &amp; time</span><span class="bm3d-step" data-step="3">3 · Your details</span>';
    bookingForm.prepend(steps);
    var svc = bookingForm.querySelector('[name="service_id"]');
    var date = bookingForm.querySelector('[name="date"]');
    var name = bookingForm.querySelector('[name="visitor_name"]');
    function refreshSteps() {
      var s1 = steps.querySelector('[data-step="1"]'), s2 = steps.querySelector('[data-step="2"]'), s3 = steps.querySelector('[data-step="3"]');
      if (svc && svc.value) { s1.classList.add('is-done'); s1.classList.remove('is-active'); s2.classList.add('is-active'); }
      if (date && date.value) { s2.classList.add('is-done'); s2.classList.remove('is-active'); s3.classList.add('is-active'); }
      if (name && name.value.trim()) { s3.classList.add('is-done'); }
    }
    bookingForm.addEventListener('input', refreshSteps); bookingForm.addEventListener('change', refreshSteps);
    refreshSteps();
  }

  /* ---- Time-slot buttons: single-select + "best" hint (progressive) ---- */
  document.addEventListener('click', function (e) {
    var slot = e.target.closest('.bm3d-slot:not(.is-busy)');
    if (!slot) return;
    var wrap = slot.closest('.bm3d-slots') || document;
    wrap.querySelectorAll('.bm3d-slot.is-selected').forEach(function (s) { s.classList.remove('is-selected'); });
    slot.classList.add('is-selected');
    var hidden = document.querySelector('input[name="time_slot"], input[name="time"]');
    if (hidden && slot.dataset.time) hidden.value = slot.dataset.time;
  });

  /* ---- Copy-to-clipboard buttons: [data-copy="text"] ---- */
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-copy]');
    if (!btn || !navigator.clipboard) return;
    navigator.clipboard.writeText(btn.getAttribute('data-copy')).then(function () { toast('Copied to clipboard'); });
  });

  /* ---- Command palette (admin): Ctrl/Cmd+K jumps between modules ---- */
  var paletteLinks = [
    ['Dashboard', '/admin.php'], ['Bookings', '/admin.php?view=bookings'], ['Shop', '/admin.php?view=shop'],
    ['Customers', '/admin.php?view=customers'], ['Inventory', '/admin.php?view=inventory'],
    ['Finance', '/admin.php?view=finance'], ['Billing', '/admin.php?view=billing'], ['Payments', '/admin.php?view=payments'],
    ['Team', '/admin.php?view=team'], ['Chat', '/admin.php?view=chat_wizard'], ['WhatsApp', '/admin.php?view=whatsapp'],
    ['Meetings', '/admin.php?view=meetings'], ['Marketing', '/admin.php?view=marketing'],
    ['Landing Pages', '/admin.php?view=landing_builder'], ['Forms', '/admin.php?view=form_builder'],
    ['Reports', '/admin.php?view=reports'], ['Settings', '/admin.php?view=settings'],
    ['Experience Studio', '/admin.php?view=experience'], ['POS', '/pos/index.php'], ['Public site', '/']
  ];
  if (document.body.classList.contains('bookme-admin')) {
    var palette = document.createElement('div'); palette.className = 'bm3d-palette'; palette.setAttribute('role', 'dialog'); palette.setAttribute('aria-label', 'Jump to a module');
    palette.innerHTML = '<div class="bm3d-palette-box"><input type="text" placeholder="Type a module…  (Esc to close)" aria-label="Search modules"><div class="bm3d-palette-list"></div></div>';
    document.body.appendChild(palette);
    var input = palette.querySelector('input'), list = palette.querySelector('.bm3d-palette-list');
    function renderPalette(q) {
      var ql = (q || '').toLowerCase();
      var items = paletteLinks.filter(function (l) { return !ql || l[0].toLowerCase().indexOf(ql) !== -1; });
      list.innerHTML = items.map(function (l) { return '<a href="' + l[1] + '"><span>→</span>' + l[0] + '</a>'; }).join('') || '<p style="padding:14px 18px;color:#64748b">No module matches.</p>';
      var first = list.querySelector('a'); if (first) first.classList.add('is-active');
    }
    function openPalette() { palette.classList.add('is-open'); renderPalette(''); input.value = ''; setTimeout(function () { input.focus(); }, 30); }
    function closePalette() { palette.classList.remove('is-open'); }
    document.addEventListener('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); palette.classList.contains('is-open') ? closePalette() : openPalette(); }
      if (e.key === 'Escape') closePalette();
      if (e.key === 'Enter' && palette.classList.contains('is-open')) { var a = list.querySelector('a.is-active'); if (a) window.location.href = a.getAttribute('href'); }
    });
    input.addEventListener('input', function () { renderPalette(input.value); });
    palette.addEventListener('click', function (e) { if (e.target === palette) closePalette(); });
    /* Hint chip in the admin topbar, if a topbar exists */
    var topbar = document.querySelector('.bookme-shell header, header');
    if (topbar && !document.querySelector('[data-bookme-motion-toggle]')) {
      var hint = document.createElement('button'); hint.type = 'button'; hint.className = 'bm3d-motion-toggle'; hint.setAttribute('data-bookme-motion-toggle', '');
      hint.textContent = motionOff ? '▶ Motion: Off' : '⏸ Motion: On';
      hint.style.marginLeft = '10px'; topbar.appendChild(hint);
    }
  }
})();
