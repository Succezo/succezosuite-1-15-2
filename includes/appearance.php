<?php
declare(strict_types=1);

/** Shared document chrome for the server-rendered admin and public entry points. */
function appearance_controls(): string {
    return '<div class="appearance-switch" role="group" aria-label="Color theme" data-appearance-controls>'
        .'<button type="button" data-set-theme="light" aria-label="Use light theme" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"/></svg><span>Light</span></button>'
        .'<button type="button" data-set-theme="dark" aria-label="Use dark theme" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.4 14A8.8 8.8 0 0 1 10 3.6 8.8 8.8 0 1 0 20.4 14Z"/></svg><span>Dark</span></button>'
        .'<button type="button" data-set-theme="system" aria-label="Use system theme" aria-pressed="true"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="13" rx="2"/><path d="M8 21h8m-4-4v4"/></svg><span>System</span></button></div>';
}

function appearance_document(string $html): string {
    foreach (headers_list() as $header) {
        if (stripos($header,'Content-Disposition:')===0 && stripos($header,'attachment')!==false) return $html;
        if (stripos($header,'Content-Type:')===0 && stripos($header,'text/html')===false && stripos($header,'application/xhtml+xml')===false) return $html;
    }
    // Do not decorate API payloads, fragments, XML, downloads or email body strings.
    if (!preg_match('/\A\s*(?:<!doctype\s+html[^>]*>\s*)?<html\b/i',$html)
        || !preg_match('/<head\b[^>]*>/i',$html) || stripos($html,'</body>')===false
        || str_contains($html,'id="bookme-appearance-bootstrap"')) return $html;
    $html=preg_replace('/(<head\b[^>]*>)/i','$1<script id="bookme-appearance-bootstrap" src="/js/appearance.js?v=20261021.1"></script>',$html,1);
    $html=preg_replace('/<\/head>/i','<link rel="stylesheet" href="/css/appearance.css?v=20261021.1"></head>',$html,1);
    // V1.5 system-wide UI layer (see css/bookme-ui.css + js/bookme-ui.js).
    // Injected here — not per-template — so admin, POS, login, public and
    // every other server-rendered page get it from the same place.
    // Idempotent: the early return above (bookme-appearance-bootstrap
    // already present) stops a second decoration, and these guards stop
    // a duplicate link/script if the template already added them.
    if (!str_contains($html,'bookme-ui.css')) $html=preg_replace('/<\/head>/i','<link rel="stylesheet" href="/css/bookme-ui.css?v=1.5"></head>',$html,1);
    if (!str_contains($html,'bookme-ui.js')) $html=preg_replace('/<\/head>/i','<script defer src="/js/bookme-ui.js?v=1.5"></script></head>',$html,1);
    // V1.13 modern elegant layer (see css/bookme-modern.css + js/bookme-modern.js).
    if (!str_contains($html,'bookme-modern.css')) $html=preg_replace('/<\/head>/i','<link rel="stylesheet" href="/css/bookme-modern.css?v=1.13"></head>',$html,1);
    if (!str_contains($html,'bookme-modern.js')) $html=preg_replace('/<\/head>/i','<script defer src="/js/bookme-modern.js?v=1.13"></script></head>',$html,1);
    // V1.15 shared form behaviour (see js/bookme-forms.js): toasts,
    // disable-on-submit and one confirmation pattern, everywhere.
    if (!str_contains($html,'bookme-forms.js')) $html=preg_replace('/<\/head>/i','<script defer src="/js/bookme-forms.js?v=1.15"></script></head>',$html,1);
    if (class_exists('Branding') && function_exists('get_setting')) $html=preg_replace('/<\/head>/i',Branding::head().'</head>',$html,1);
    if (!str_contains($html,'data-appearance-controls')) {
        $html=preg_replace('/<\/body>/i','<aside class="appearance-floating" aria-label="Appearance">'.appearance_controls().'</aside></body>',$html,1);
    }
    return $html;
}
