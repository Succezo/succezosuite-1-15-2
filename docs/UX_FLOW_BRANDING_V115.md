# SuccezoSuite 1.15.0 — UX stability + flow customization + branding depth

Feature release over 1.14.2. No schema migration is required: the two new
tables (`bm15_service_fields`, `bm15_booking_answers`) are created
automatically on first use, exactly like the `bm11_*` tables. Upgrade is a
drop-in file replace from 1.14.2 (keep `config/db.php`, `uploads/`, and the
database, as usual).

## Tier 1 — Stable usage (shared UX behaviour)

- **New `js/bookme-forms.js`, injected into every HTML document by
  `appearance_document()`** (admin, POS, login, public, portal): a toast
  system (`window.showToast`), disable-on-submit for POST forms (double
  clicks can no longer double-submit; buttons re-enable on back/forward
  navigation), and one confirmation pattern via `data-confirm`. Forms opt
  out with `data-no-disable`. Nothing about what a form submits changed.
- **Operations views use toasts, not blocking alerts**, on errors
  (accounting, branches, pipeline, subscriptions, payroll, plus the new
  booking-fields view). A toast fallback to `alert()` remains only if the
  shared script fails to load.
- **Dead code removed:** the pre-`BookingService` direct INSERT block in
  `api/public.php` `submit-booking` was unreachable (`json_response()`
  exits on every path above it) and is deleted; `BookingService::create()`
  is now the single booking writer on all four entry points.

## Tier 2 — Flow customization

- **Per-service booking questions** (`includes/bookme-15.php`,
  `api/v15.php`, admin view `Booking Questions` under Operations, nav
  entry added, admin-only): text, long text, number, choice list,
  tick box, date; required flag; ordering; deactivate (keeps past
  answers). Validation lives in `BookingService::create()` — required
  answers are enforced and answers are stored in the same transaction as
  the booking, so a booking can never exist with missing/invalid answers.
  Unknown field ids are rejected, so answers cannot be injected into
  another business's fields; answers are readable only through that
  business's booking.
- **Questions render on both public booking surfaces:** the dedicated
  booking page and the landing-page booking block fetch a service's
  questions from a new public endpoint (`api/public.php?service_fields=`)
  that returns only the questions themselves, and submit them as
  `answers[field_id]`. Required questions apply to every booking entry
  point (booking page, landing pages, API, chat wizard) — this is stated
  in the admin view, because a required question will reject bookings
  from channels that do not ask it.
- **Approval workflow rule:** a business-set `approval_auto_threshold`
  (Settings > Workflows, 0 = disabled) auto-approves requests at or under
  the amount, recorded as `decided_by='system'` with an audit row. Larger
  requests still wait for a human, and an already-decided approval is
  still decided only once.
- **Checkout flow settings** (Settings > Checkout, enforced per store in
  `create_order`): guest checkout allowed or login-required, and terms
  acceptance required or not. Both default to the previous behaviour
  (guests allowed, terms not required), so existing stores change nothing
  unless they opt in.

## Tier 3 — Branding depth

- **Full palette, not one color:** `Branding::head()` now emits
  `--business-color` (primary), `--business-color-2` (secondary) and
  `--business-accent`, applied through the same document injection as
  before (admin, public pages, storefront).
- **Palette editor with live preview in Settings > Branding & SEO:**
  color pickers with hex fields for primary/secondary/accent, five
  one-click presets (Royal, Emerald, Rose, Amber, Slate), and a live
  preview card (logo, name, tagline, sample buttons) that updates as
  colors change. Invalid hex values are rejected server-side.
- **Custom CSS** (Settings, max 4000 characters): appended to the brand
  style block. Tags, scripts, `@import`, `expression()` and `javascript:`
  are stripped, and any value containing them blanks the whole block
  instead of partially cleaning it.
- **Invoice branding:** the public invoice page (`public/billing/view.php`)
  now shows the business logo and tagline above the invoice header,
  instead of the business name in plain text only.

## Files changed vs 1.14.2

New: `includes/bookme-15.php`, `api/v15.php`, `views/booking_fields.php`,
`js/bookme-forms.js`, `docs/UX_FLOW_BRANDING_V115.md` (this file).
Changed: `includes/branding.php`, `includes/booking.php`,
`includes/bookme-11.php` (auto-threshold only), `includes/appearance.php`,
`api/public.php`, `api/shop.php`, `views/settings.php`,
`views/{accounting,branches,pipeline,subscriptions,payroll}.php` (toast),
`public/booking/index.php`, `public/page.php`,
`public/billing/view.php`, `templates/layout.php`, `admin.php`,
`config/config.php`, `VERSION`, `CHANGELOG.md`.

## Tests

- **New test_29: 30/30** — palette vars + custom-CSS sanitization
  (script stripped, `@import` blanked, oversize rejected, bad hex
  rejected), invoice logo/tagline, field CRUD + validation (required,
  select options, unknown field/type, cross-business), answers
  store/read/tenant-hide, deactivate, auto-threshold (small approved,
  large pending), checkout gates, settings groups, booking wiring,
  public endpoint + both renderings, API/view/nav, forms.js behaviour +
  injection, ops toast usage.
- **Lineage suites all green:** test_16..test_28 (10+17+16+20+30+33+17+23+
  34+35+13+43+26). **PHP lint 276/276, node --check 14/14 JS files.**
- Two harness issues found during the run, both in the test (not the
  app): this VM's PHP lacks mbstring, so test_29 carries an ASCII-only
  polyfill (production PHP requires mbstring, as before); the first
  deactivate check used a test services table without `is_active` /
  `deleted_at` columns and was corrected.

## Honestly not done (stated, not hidden)

- Operations actions still full-page reload on success; the toast work
  replaces error alerts, but state-preserving (no-reload) success handling
  is a further pass, as are the remaining `alert()` calls in shop,
  meetings, labels, landing builder, experience and integrations views.
- Accessibility was not re-audited beyond Operations + portal; POS and
  checkout small-screen behaviour is still unverified here, as are the
  standing items (CI run on push, real-MySQL run, browser pass on your
  machine, live gateway charge).
- The chat wizard does not render intake questions (it posts through
  `BookingService::create()`, so validation still applies — see the
  required-question note above). Per-branch storefront identity and a
  custom domain per business remain future work.
