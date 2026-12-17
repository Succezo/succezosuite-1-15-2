# BookMe V1.14 — SEO + Production-Grade Remediation (one pass, over V1.13)

Same app, same modules, same database. No new tables, no new schema file,
no rebuild, no prototype. V1.13 was copied forward; the diff vs V1.13 is
exactly the 16 files listed in "Files changed" — nothing else was touched,
so no existing flow, view, API, or business rule was rewritten.

## Method

This is the second full pass of both specs (SEO remediation first shipped as
V1.8, production audit first shipped as V1.9). The work this time was a
**re-audit of the current codebase**, not a re-run of the old checklists:
every V1.8/V1.9 fix was re-verified as still present in V1.13 before anything
new was claimed, and only gaps that are real in V1.13 were fixed. Items that
were already correct are listed under "Verified intact" and are NOT claimed
as new work.

## Verified intact (re-checked in V1.13, unchanged)

- Central `Seo::head()`: unique title + brand, description, single absolute
  HTTPS canonical, OG + Twitter/X, JSON-LD from real data only, GA only with
  a real `G-` id, `indexable()` true only in production on non-local HTTPS.
- `Seo::notFound()`: real 404 + noindex header/meta + Home link; used by
  router, `/p/`, `/page/`, home, and all shop 404 exits — no soft 404s.
- Sitemap (`scripts/seo-endpoints.php`): only `Seo::pages()` output —
  canonical, HTTPS, indexable, 200-only in principle, deduped by path,
  AI-sourced pages without human review + sources excluded (defense in depth
  for the publish-time AI gate in `includes/content-policy.php`); emitted
  only when `Seo::indexable()`, otherwise a valid empty urlset.
- Robots: disallows admin/api/manage/install/login/reset/2FA/pos/payment/
  checkout, explicitly allows css/js/assets/uploads, references the sitemap,
  and returns `Disallow: /` outside production (no environment noindex leak).
- URL architecture: case/trailing-slash 301 canonicalization, shop
  canonicals strip `search`/`sort`, `?page=1` 301s to the clean listing.
- Config headers: global `X-Robots-Tag: noindex, nofollow` for every
  non-public route, HTTPS→301 redirect, HSTS on HTTPS, nosniff,
  SAMEORIGIN, Referrer-Policy, Permissions-Policy, CSP directives.
- `.htaccess` + `succezosuite-nginx.conf`: gzip/brotli, static 7-day caching,
  image/JSON expiry, HSTS (TLS listener only).
- Auth/RBAC/tenancy: rate-limited login, lockout, 2FA pending state, reset
  invalidates tokens + TOTP, fail-closed staff modules, all `bm11_*`
  queries admin-scoped, portal lookup requires email AND phone and returns
  only that customer's own records, rate-limited by `guard_public_booking()`.
- `api/v11.php`: authenticated actions behind `require_auth()` (+ CSRF via
  `guard_api()` on POST), generic 500 with `error_log` — no exception text
  reaches the client. No TODO/FIXME and no hardcoded secret was found in
  the new Operations code (grep sweep).
- Booking state machine (V1.10), order whitelist (V1.9), WA queue atomic
  claim + retry ladder (V1.9/V1.10), backup validate-first + safety backup
  (V1.10), cron reminder idempotency (V1.9) — all still present.
- Each new Operations view has exactly one H1; the storefront cart images
  already carry alt + dimensions from V1.8.

## Bugs fixed in V1.14

### P1 — Subscriptions never billed unless an admin clicked (background jobs)
`BookMe11::billingRun()` existed and was idempotent, but nothing ever
called it on a schedule: the only trigger was the "Run billing" button in
the Subscriptions view. A due subscription could sit uncharged
indefinitely. Fix: `cron.php` step 7 now iterates every `admins` row and
runs `billingRun()` per admin. Per-admin try/catch + `error_log` means one
admin's failure cannot stop the others, and the cron JSON reports
`subscription_charges` and `subscription_errors`. Safety properties are
unchanged: charges are recorded as `'due'` only — cron can never mark money
as received — and conversion to a real invoice stays the explicit
`charge-to-invoice` action from V1.12. Note: this takes effect only if
cron is actually scheduled (it was already required for reminders and the
WhatsApp queue); if cron is not scheduled, billing stays manual.

### P2 — Operations views + portal inputs had no accessible name (accessibility)
Every input/select in `views/branches.php`, `views/accounting.php`,
`views/payroll.php`, `views/pipeline.php`, `views/subscriptions.php`,
`views/reports.php` and `portal.php` used placeholder text only — a
placeholder is not a reliable accessible name, so screen readers announced
these controls unnamed. Fix: an `aria-label` derived from the placeholder
(or field name for selects) on all 51 visible controls (hidden CSRF/view
fields excluded). One script-introduced corruption was caught by the test
harness itself: the reports date inputs embed `<?= ... ?>` in their value
attribute, and the first labelling pass inserted the label inside the PHP
expression. Both lines were repaired by hand and the harness now asserts
no `? aria-label` corruption exists anywhere.

### P2 — Customer portal was an orphan page (internal linking)
`/portal.php` had no inbound link from anywhere in the app. Fix: the public
storefront footer now links "Customer Portal" — the natural place, since
it is the shop's own customers who use it to check bookings and invoices.

### P3 — Admin/auth pages relied on headers alone for non-indexability
Admin pages, login, and 2FA were protected by the global
`X-Robots-Tag: noindex` header and robots.txt disallows, but carried no
robots meta tag — a single layer of defense. Fix: `<meta name="robots"
content="noindex, nofollow">` added to `templates/layout.php` (covers all
42 admin views + POS), `login.php`, and `verify-2fa.php`. Public valuable
pages are untouched and remain `index, follow` via `Seo::head()`.

### P3 — Portal not covered by robots.txt
`robots.txt` disallowed every other utility area but not the portal.
Fix: `Disallow: /portal.php` added. This is belt-and-braces only — the
portal already sends noindex header + meta; robots.txt is not used as a
substitute for noindex.

### P3 — `color-mix` without a fallback (CSS compat, V1.13 layer)
`.workspace-topbar` in `css/bookme-modern.css` used `color-mix(...)` with
no fallback, so older browsers would get no topbar background at all.
Fix: a solid `background: var(--m-surface)` declaration now precedes the
`color-mix` line. Visual result is unchanged in current browsers.

### P3 — Portal used a plain `<div>` wrapper (semantics)
The portal's outer container is now a `<main>` landmark. It already had
exactly one H1; its H2 result headings were already correct.

## Deliberately NOT changed (same standing limits as V1.8/V1.9/V1.13)

- No hreflang (no language-specific URLs exist); no fake schema; no
  stricter CSP (inline scripts/styles are legitimate in this app).
- No CDN/HTTP3/AVIF pipeline — deployment-level, not code-level.
- No auto-application of webhooks, no auto-marking subscription charges
  paid, no offline POS (IndexedDB queue + conflict handling — separate
  build), no shop online checkout (COD only; Razorpay initiation exists
  for subscriptions/payments via the business's own keys).
- Wildcard CORS on several APIs was assessed in V1.9 and intentionally
  kept (session cookies not readable cross-origin under `*`, writes
  CSRF-guarded, public catalog embeds may rely on it).
- No FKs retrofitted by default (V1.10's `scripts/check-integrity.php` +
  `scripts/add-foreign-keys.php` remain the closable path).
- Full server-side translation remains out (JS sidebar/common-words layer
  only); the app remains one-login-per-business (no org-wide staff
  hierarchy), so branch scoping applies to staff-role logins with
  assignments under their own id.

## Files changed

- `cron.php` — step 7 subscription billing (P1).
- `views/branches.php`, `views/accounting.php`, `views/payroll.php`,
  `views/pipeline.php`, `views/subscriptions.php`, `views/reports.php`,
  `portal.php` — aria-labels (+ `<main>` on portal).
- `templates/layout.php`, `login.php`, `verify-2fa.php` — robots noindex meta.
- `scripts/seo-endpoints.php` — robots disallows `/portal.php`.
- `views/storefront.php` — footer Customer Portal link.
- `css/bookme-modern.css` — topbar background fallback.
- `config/config.php` (`APP_VERSION` → `1.14.0`), `VERSION`, `CHANGELOG.md`,
  this file.

## Tests

New harness `~/workspace/tests/test_24.php`: **34/34 passed** — indexation
metas, robots disallows + sitemap reference + asset allows, sitemap
exclusions + dedupe + AI gate, canonical/OG/Twitter, 404 behaviour,
headers + 301 + compression/caching, portal link + `<main>` + single H1,
51/51 labelled controls with no label corruption, CSS fallback, cron step
shape, live cron-equivalent billing (1 charge, then 0 on rerun,
status `due`), v11 generic 500 + portal two-factor lookup.

Regressions, all passing: 10/10 test_16, 17/17 test_17, 16/16 test_18,
20/20 test_19, 30/30 test_20, 33/33 test_21, 17/17 test_22, 23/23 test_23.
PHP lint clean on all 283 PHP files; `node --check` clean on the modern,
UI, and 3D scripts. Diff vs V1.13 confirms only the 16 files above
changed (78 diff lines).

## Final validation matrix (evidence: test_24 + source inspection)

| Area | Result | Evidence |
|---|---|---|
| Noindex | PASS | Layout/login/2FA/portal metas + global header + robots disallows |
| Broken links | PASS | 42/42 views resolve (V1.13 audit); portal now linked; no new route added |
| Meta titles | PASS | `Seo::head()` unique title + brand, verified in source |
| Meta descriptions | PASS | `Seo::head()` dynamic description, fallback to title, never empty |
| H1 hierarchy | PASS | 1 H1 per new view + portal; verified in test_24 |
| Canonicals | PASS | Single absolute HTTPS canonical via `Seo::head()`; shop strips params |
| Sitemap | PASS | Valid XML, deduped, canonical/indexable only, AI gate, portal excluded |
| Robots | PASS | Syntax valid, assets allowed, sitemap referenced, utilities disallowed |
| URL architecture | PASS | Lowercase, stable, 301 canonicalization, no parameter duplicates indexed |
| Redirects | PASS | 301 HTTPS + `?page=1` + case/slash; no chains introduced |
| HTTP status | PASS | Real 404 via `Seo::notFound()`; 405/409/401 paths intact |
| Structured data | PASS | JSON-LD from real data only; no fake entities |
| Open Graph | PASS | og:title/description/url/type/image/site_name via `Seo::head()` |
| Twitter/X | PASS | twitter:card/title/description/image via `Seo::head()` |
| Image SEO | PASS | Cart images alt + dimensions (V1.8); no new images added |
| LCP | PARTIAL | Cannot be measured from this VM; render-blocking CSS unchanged, no new render-blocking asset added, hero is server-rendered HTML |
| INP | PARTIAL | No new JS bundle; modern/UI/3D scripts are `defer`; no long-task measurement possible here |
| CLS | PARTIAL | Dimensions on cart images, fallback background added; field measurement needs a real browser/device |
| TTFB | PARTIAL | No query change in this release; server timing needs production hosting |
| Mobile | PASS* | V1.13 responsive layer untouched; *live rendering on real devices still not run here (standing limit) |
| Accessibility | PASS | 51/51 controls labelled, `<main>` landmark, focus rings + reduced motion from V1.13 |
| HTTPS | PASS | 301 redirect, HSTS on HTTPS, HTTPS canonical/sitemap/images |
| Security headers | PASS | HSTS, CSP, nosniff, SAMEORIGIN, Referrer + Permissions-Policy |
| Caching | PASS | Static 7-day + image/JSON expiry; HTML stays private (CSRF tokens) |
| Compression | PASS | gzip + brotli in .htaccess/nginx configs |
| Analytics | PASS | GA only with a real `G-` id; no duplicate tracking found |
| Error monitoring | PASS | Cron reports per-step results incl. new subscription counts; errors logged, generic to clients |
| AI content safeguards | PASS | Publish-time gate + sitemap AI exclusion, both re-verified |
| Regression tests | PASS | 34/34 new + 166/166 earlier suites + lint + node check |
| Production build | PASS | PHP app has no build step; lint + all suites green |

## Production readiness: CONDITIONALLY READY

Same standing conditions as V1.9, plus one new one: schedule `cron.php`
(or the subscription billing in it never runs). Still required on Vu's
side: run the V1.9/V1.10/V1.11 migrations once on an existing database
(if not already run), a real-MySQL run, a browser pass on his own machine
(including a phone/tablet/desktop look at V1.13's responsive layer), and
his own provider credentials for any live gateway/calendar/sending. No
P0 and no P1 issue remains open in code; the P1 found in this pass
(subscription billing) is fixed above.
