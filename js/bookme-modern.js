/* BookMe V1.13 — modern behaviour. Progressive enhancement only:
   if this file fails, every page still works exactly as before.
   - Mobile drawer navigation (replaces the old hidden-toggle).
   - Responsive tables: each <td> gets its column label so phones can
     render rows as elegant cards (see bookme-modern.css).
   - Forms: first invalid field is focused on submit for keyboard users. */
(function () {
  'use strict';
  function ready(fn) {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
    else fn();
  }
  ready(function () {
    var sidebar = document.getElementById('admin-navigation');
    var menuBtn = document.querySelector('.bmu-mobile-menu');
    if (sidebar && menuBtn) {
      var backdrop = document.createElement('div');
      backdrop.className = 'bm-nav-backdrop';
      backdrop.setAttribute('aria-hidden', 'true');
      document.body.appendChild(backdrop);
      var close = function () { document.body.classList.remove('bm-nav-open'); menuBtn.setAttribute('aria-expanded', 'false'); };
      menuBtn.addEventListener('click', function () {
        var open = document.body.classList.toggle('bm-nav-open');
        menuBtn.setAttribute('aria-expanded', String(open));
      });
      backdrop.addEventListener('click', close);
      sidebar.querySelectorAll('a').forEach(function (a) { a.addEventListener('click', close); });
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
      window.addEventListener('resize', function () { if (window.innerWidth >= 768) close(); });
    }
    document.querySelectorAll('table').forEach(function (table) {
      var headers = Array.prototype.map.call(table.querySelectorAll('thead th'), function (th) { return th.textContent.trim(); });
      if (!headers.length) return;
      table.querySelectorAll('tbody tr').forEach(function (tr) {
        Array.prototype.forEach.call(tr.children, function (td, i) {
          if (td.tagName === 'TD' && headers[i] && !td.hasAttribute('data-label')) td.setAttribute('data-label', headers[i]);
        });
      });
    });
    document.querySelectorAll('form').forEach(function (form) {
      form.addEventListener('invalid', function (e) { if (e.target && e.target.focus) e.target.focus(); }, true);
    });
  });
})();
