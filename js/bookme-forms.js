// SuccezoSuite 1.14.3 — shared form behaviour (Tier 1, UX stability).
// Injected into every HTML document by appearance_document(), so admin,
// POS, login, public and portal pages all share one behaviour:
//  - Toasts instead of blocking alert() dialogs (window.showToast).
//  - Submit buttons disable while a POST form is submitting, so a double
//    click cannot double-submit; re-enabled on back/forward navigation.
//  - Elements with data-confirm="..." ask once before acting, so
//    destructive actions share one confirmation pattern.
// Forms opt out of disable-on-submit with data-no-disable. Nothing here
// changes what a form submits — only how it behaves while submitting.
(function () {
    function ensureStyles() {
        if (document.getElementById('bm-toast-styles')) return;
        var st = document.createElement('style');
        st.id = 'bm-toast-styles';
        st.textContent = '#bm-toasts{position:fixed;right:16px;bottom:16px;z-index:9999;display:flex;flex-direction:column;gap:8px;max-width:min(92vw,380px)}'
            + '.bm-toast{padding:12px 16px;border-radius:10px;color:#fff;font-size:14px;box-shadow:0 8px 24px rgba(0,0,0,.25);cursor:pointer}'
            + '.bm-toast[data-kind="error"]{background:#b91c1c}.bm-toast[data-kind="success"]{background:#15803d}.bm-toast[data-kind="info"]{background:#1e40af}';
        document.head.appendChild(st);
    }
    window.showToast = function (message, kind) {
        ensureStyles();
        var box = document.getElementById('bm-toasts');
        if (!box) { box = document.createElement('div'); box.id = 'bm-toasts'; box.setAttribute('aria-live', 'polite'); document.body.appendChild(box); }
        var el = document.createElement('div');
        el.className = 'bm-toast';
        el.dataset.kind = kind === 'success' ? 'success' : (kind === 'error' ? 'error' : 'info');
        el.setAttribute('role', kind === 'error' ? 'alert' : 'status');
        el.textContent = String(message);
        el.addEventListener('click', function () { el.remove(); });
        box.appendChild(el);
        setTimeout(function () { el.remove(); }, 4500);
    };
    window.bmReloadWithToast = function (message) {
        try {
            sessionStorage.setItem('bm-toast', String(message));
            sessionStorage.setItem('bm-scroll-y', String(window.scrollY || 0));
        } catch (err) {}
        location.reload();
    };
    document.addEventListener('DOMContentLoaded', function () {
        try {
            var msg = sessionStorage.getItem('bm-toast');
            var y = sessionStorage.getItem('bm-scroll-y');
            sessionStorage.removeItem('bm-toast');
            sessionStorage.removeItem('bm-scroll-y');
            if (msg) window.showToast(msg, 'success');
            if (y !== null && !isNaN(parseInt(y, 10))) window.scrollTo(0, parseInt(y, 10));
        } catch (err) {}
    });
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || form.method.toLowerCase() !== 'post') return;
        if (form.hasAttribute('data-no-disable')) return;
        form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (btn) {
            if (btn.disabled) return;
            btn.disabled = true;
            btn.setAttribute('aria-disabled', 'true');
        });
    }, true);
    window.addEventListener('pageshow', function () {
        document.querySelectorAll('button[type="submit"][disabled], input[type="submit"][disabled]').forEach(function (btn) {
            btn.disabled = false;
            btn.removeAttribute('aria-disabled');
        });
    });
    document.addEventListener('click', function (e) {
        var el = e.target.closest('[data-confirm]');
        if (!el) return;
        if (!window.confirm(el.getAttribute('data-confirm'))) { e.preventDefault(); e.stopPropagation(); }
    }, true);
})();
