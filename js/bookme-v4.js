/* BookMe v4 — modern layer: PWA registration + 3D extras.
   PWA: only registers when served over https or localhost, and the
   service worker caches static assets only (see sw.js). If registration
   fails, the app works exactly as before — no error is shown to the user.
   3D extras: flip cards [data-flip] and progress rings [data-ring]. */
(function () {
  'use strict';
  if ('serviceWorker' in navigator && (window.location.protocol === 'https:' || window.location.hostname === 'localhost')) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register('/sw.js').catch(function () { /* offline support is optional */ });
    });
  }
  /* Flip card: click/tap toggles, hover lifts (desktop). Markup:
     <div class="bm4-flip" data-flip><div class="bm4-flip-inner">
       <div class="bm4-flip-face bm4-flip-front">…</div>
       <div class="bm4-flip-face bm4-flip-back">…</div></div></div> */
  document.addEventListener('click', function (e) {
    var card = e.target.closest('[data-flip]');
    if (card) card.classList.toggle('is-flipped');
  });
  /* Progress ring: <svg data-ring="72"> draws a 72% ring on load. */
  document.querySelectorAll('[data-ring]').forEach(function (el) {
    var pct = Math.max(0, Math.min(100, parseFloat(el.getAttribute('data-ring') || '0')));
    var circle = el.querySelector('circle.bm4-ring-bar');
    if (!circle) return;
    var r = parseFloat(circle.getAttribute('r') || '44');
    var c = 2 * Math.PI * r;
    circle.style.strokeDasharray = c;
    circle.style.strokeDashoffset = c;
    requestAnimationFrame(function () {
      circle.style.transition = 'stroke-dashoffset 1.1s cubic-bezier(.22,1,.36,1)';
      circle.style.strokeDashoffset = c * (1 - pct / 100);
    });
    var label = el.querySelector('.bm4-ring-label');
    if (label) label.textContent = Math.round(pct) + '%';
  });
})();
