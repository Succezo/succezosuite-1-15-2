import {onLCP, onCLS, onINP} from './vendor/web-vitals.js';
const config = document.querySelector('script[src="/js/observability.js"]');
const canonical = document.querySelector('link[rel=canonical]');
const path = canonical ? new URL(canonical.href).pathname : location.pathname;
const report = (name, value) => {
  if (config.dataset.rum !== '1') return;
  navigator.sendBeacon('/api/vitals.php', new Blob([JSON.stringify({name,value,path,csrf_token:config.dataset.csrf})], {type:'application/json'}));
};
onLCP(m => report('LCP', m.value));
onCLS(m => report('CLS', m.value));
onINP(m => report('INP', m.value));
addEventListener('error', () => report('JS_ERROR', 1));
addEventListener('unhandledrejection', () => report('JS_ERROR', 1));

const id = config.dataset.ga;
if (id) {
  const activate = () => {
    window.dataLayer = window.dataLayer || [];
    window.gtag = function(){window.dataLayer.push(arguments);};
    window.gtag('js', new Date());
    window.gtag('config', id, {page_location:canonical?.href || location.origin+path});
    const script = document.createElement('script');
    script.async = true;
    script.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(id);
    document.head.append(script);
  };
  let consent = null;
  try {consent = localStorage.getItem('bookme-analytics');} catch {}
  if (consent === 'yes') activate();
  else if (consent === null) {
    const panel = document.createElement('aside');
    panel.className = 'analytics-consent'; panel.setAttribute('aria-label','Analytics preference');
    panel.innerHTML = '<p>Allow anonymous usage analytics to help improve this site?</p><button type="button" data-allow="yes">Allow analytics</button> <button type="button" data-allow="no">Decline</button>';
    panel.addEventListener('click', event => {
      const choice = event.target.dataset.allow;
      if (!choice) return;
      try {localStorage.setItem('bookme-analytics', choice);} catch {}
      if (choice === 'yes') activate();
      panel.remove();
    });
    document.body.append(panel);
  }
}
