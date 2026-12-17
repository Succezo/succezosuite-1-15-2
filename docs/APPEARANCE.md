# Shared appearance system

The application provides **Light**, **Dark** and **System** controls in the administrator header and Settings → Appearance. Standalone public and authentication documents use the same control in a compact floating landmark. The default follows the device preference. A selection is saved locally in this browser and follows navigation, reloads and other tabs on the same origin. It is a browser preference, independent of business credentials or account permissions.

The visual language uses violet and teal accents, a pale canvas or deep navy surfaces, consistent typography, rounded panels, clear active navigation, restrained shadows and semantic status colors. Dashboard content uses actual stored counts and bookings. Settings labels and descriptions use business terminology; form names, credentials, CSRF protection and save behavior are retained.

Dashboard orbit graphics and the short workspace entrance use CSS transforms. Content stays fully opaque; theme foreground/background colors switch immediately so color interpolation cannot create a low-contrast intermediate state. The operating system's reduced-motion setting disables animations and transitions. Print styles hide theme controls and navigation, restore light surfaces and retain readable financial amounts. Receipt typography can retain its existing monospace font. Product images and user media are not inverted.

## Shared implementation

- `includes/appearance.php` decorates complete HTML documents through the application's existing HTTP output buffer. The early, local bootstrap script applies the chosen theme before styles paint; the local stylesheet loads after page styles. Existing admin controls suppress duplicate floating controls. API responses, fragments, XML, attachments and other non-HTML responses are preserved. CLI export output is not decorated automatically.
- `js/appearance.js` validates the three allowed modes, handles disabled local storage, updates pressed states, observes device-theme changes in System mode and synchronizes changes across tabs. The storage key is `bookme.appearance.v1`; it contains only the appearance preference. No theme database migration or network save is needed.
- `css/appearance.css` owns `--ui-*` design tokens, shared chrome, existing utility-class compatibility, native form colors, calendar colors, responsive navigation and motion/print preferences. Existing business colors and content remain available. New components should use these tokens rather than introducing fixed light backgrounds.
- `templates/layout.php`, `views/dashboard.php`, `views/settings.php` and `login.php` provide the refreshed shared shell and entry screens. Theme actions use `type="button"` and do not submit business settings forms.

Assets are served locally; no new runtime library, remote font, graphics package or image service was added. Existing third-party calendar/provider dependencies have not been replaced by this appearance work. Update the version query in `appearance.php` when changing the theme assets for deployment caching.

## Verification

`tests/appearance-policy.php` covers complete-document integration, duplicate prevention and preservation of non-document responses (7 checks). `tests/appearance-browser.cjs` covers both modes across ten administrator modules, POS, login and three public pages; actual canvas colors; full-page public accessibility in both modes; focused settings accessibility; saved preference and reload; keyboard activation; cross-tab synchronization; live System changes; reduced motion; print; mobile navigation/overflow; disabled storage; and JavaScript exceptions (16 checkpoints). Run `tests/seo-fixtures.php` before the browser test on a disposable installed database. The repository validation runner and CI definition include the checks in dependency order.

Verification evidence and screenshots are in the isolated sandbox's `artifacts/appearance` directory. The original implementation exposed transition contrast and a public muted-text contrast failure; those failures were preserved in earlier logs and corrected before the final run. The light canvas provides sufficient contrast for existing public muted text. Automated checks cover representative pages and do not certify arbitrary custom CSS authored in the page builder.

Preview the running sandbox at [Settings](http://127.0.0.1:8096/admin.php?view=settings). Reload an already-open page to load the new shared assets.

Testing also exposed two environment/instrumentation issues. After local midnight, the sandbox's default PHP UTC date differed from MySQL's local date, so a sales-report assertion could not find its newly created transaction. The private sandbox profile now explicitly uses `APP_TIMEZONE=Asia/Kolkata`, matching that database; production financial/timezone code was not changed. The broader timestamp normalization gate remains open. The performance probe previously sent a trusted Tab key before receiving a paint sample; the installed Web Vitals collector finalizes LCP on keydown. The probe now waits for a real LCP sample first and includes missing-sample diagnostics. Its original 2.5-second LCP and 0.1 CLS budgets are retained.

## Final validation — 21 October 2026

The integrated run passed **54/54 commands in 205.1 seconds**, exit 0, on the isolated PHP 8.5.11 / MySQL 26.7 / Edge sandbox. It includes 247-file PHP lint, asset builds, 19 migration checks, 63 HTTP smoke checks, 7 appearance policy checks, 16 appearance browser checkpoints and the existing authentication, roles, financial, inventory, chat, media, OAuth/provider, SEO/accessibility, shop, observability and local performance suites. Hosted CI and real external providers were not executed by this run.

The final four-route local mobile lab measured LCP from **468 to 1124 ms**, with maximum CLS **0.000265** (rounded). These are local single samples under 4x CPU slowdown, not production field percentiles or hosting load guarantees.

- [Full passing run](<C:/Users/premk/.cache/bookme-validation/sandbox_7881c2ade23f/artifacts/appearance-complete-20261021.log>)
- [Light dashboard](<C:/Users/premk/.cache/bookme-validation/sandbox_7881c2ade23f/artifacts/appearance/dashboard-light.png>) and [dark dashboard](<C:/Users/premk/.cache/bookme-validation/sandbox_7881c2ade23f/artifacts/appearance/dashboard-dark.png>)
- [Light settings](<C:/Users/premk/.cache/bookme-validation/sandbox_7881c2ade23f/artifacts/appearance/settings-light.png>), [dark settings](<C:/Users/premk/.cache/bookme-validation/sandbox_7881c2ade23f/artifacts/appearance/settings-dark.png>) and [mobile settings](<C:/Users/premk/.cache/bookme-validation/sandbox_7881c2ade23f/artifacts/appearance/settings-mobile.png>)
