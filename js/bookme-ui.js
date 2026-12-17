/* BookMe V1.5 — system-wide UI behaviour. Progressive enhancement only:
   if this file fails, the app works exactly as in V1.4, just plainer.
   - Tables in admin main get a scrollable, rounded wrapper.
   - Topbar gets a sidebar-collapse toggle (desktop) + a Jump button that
     opens the existing Ctrl/Cmd+K palette from js/bookme-3d.js.
   - Sidebar collapse preference persists in localStorage (per browser). */
(function () {
  'use strict';
  function ready(fn) {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
    else fn();
  }
  ready(function () {
    // Tables: wrap once, so wide tables scroll instead of breaking the card.
    document.querySelectorAll('.bookme-admin main table').forEach(function (table) {
      if (table.closest('.bmu-table-wrap') || table.closest('.bm3d')) return;
      var wrap = document.createElement('div');
      wrap.className = 'bmu-table-wrap';
      table.parentNode.insertBefore(wrap, table);
      wrap.appendChild(table);
    });

    // Sidebar collapse (desktop only; on mobile the sidebar is overlay).
    var topbar = document.querySelector('.workspace-topbar');
    var sidebar = document.getElementById('admin-navigation');
    var toggle = document.querySelector('.bmu-sidebar-toggle');
    if (topbar && sidebar && !toggle) {
      toggle = document.createElement('button');
      toggle.type = 'button';
      toggle.className = 'bmu-sidebar-toggle';
      toggle.setAttribute('aria-label', 'Collapse or expand navigation');
      toggle.innerHTML = '☰';
      topbar.insertBefore(toggle, topbar.firstChild);
    }
    var key = 'bookme.ui.sidebar-collapsed';
    try {
      if (localStorage.getItem(key) === '1' && window.innerWidth >= 768) document.body.classList.add('bmu-sidebar-collapsed');
    } catch (_) { /* private mode: collapse just won't persist */ }
    if (toggle) {
      toggle.addEventListener('click', function () {
        var collapsed = document.body.classList.toggle('bmu-sidebar-collapsed');
        try { localStorage.setItem(key, collapsed ? '1' : '0'); } catch (_) {}
        toggle.setAttribute('aria-expanded', String(!collapsed));
      });
    }

    // Jump button: opens the existing palette, or falls back to Ctrl+K.
    if (topbar && !topbar.querySelector('.bmu-jump')) {
      var jump = document.createElement('button');
      jump.type = 'button';
      jump.className = 'bmu-jump';
      jump.innerHTML = 'Jump to…<kbd>⌘K</kbd>';
      jump.addEventListener('click', function () {
        var palette = document.querySelector('.bm3d-palette');
        if (palette) {
          palette.classList.add('is-open');
          var input = palette.querySelector('input');
          if (input) setTimeout(function () { input.focus(); }, 30);
        } else {
          document.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', ctrlKey: true, bubbles: true }));
        }
      });
      topbar.appendChild(jump);
    }
  });
})();
