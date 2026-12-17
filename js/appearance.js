/* Runs before styles so a saved dark preference is applied before first paint. */
(() => {
  'use strict';
  const key = 'bookme.appearance.v1';
  const modes = ['light', 'dark', 'system'];
  const media = window.matchMedia('(prefers-color-scheme: dark)');
  let preference = 'system';
  try { const saved = localStorage.getItem(key); if (modes.includes(saved)) preference = saved; } catch (_) { /* Private storage can be unavailable. */ }
  function apply() {
    const theme = preference === 'system' ? (media.matches ? 'dark' : 'light') : preference;
    document.documentElement.dataset.theme = theme;
    document.documentElement.dataset.themePreference = preference;
    document.documentElement.style.colorScheme = theme;
    document.querySelectorAll('[data-set-theme]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.setTheme === preference)));
    window.dispatchEvent(new CustomEvent('bookme:appearance-change', {detail: {preference, theme}}));
  }
  apply();
  document.addEventListener('DOMContentLoaded', apply, {once: true});
  document.addEventListener('click', event => {
    const button = event.target.closest?.('button[data-set-theme]');
    if (!button || !modes.includes(button.dataset.setTheme)) return;
    preference = button.dataset.setTheme;
    try { localStorage.setItem(key, preference); } catch (_) { /* Keep the current page usable without persistence. */ }
    apply();
  });
  media.addEventListener('change', () => { if (preference === 'system') apply(); });
  window.addEventListener('storage', event => {
    if (event.key !== key && event.key !== null) return;
    preference = modes.includes(event.newValue) ? event.newValue : 'system';
    apply();
  });
})();
