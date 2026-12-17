# Changelog — SuccezoSuite

## 1.15.2 — Fix and check all the gaps (no migration needed)

- Legacy Integrations connect fixed: it posted to a non-existent endpoint yet always reported "Connected" (and claimed encryption it does not provide). Configure now opens the Integration Hub; the view only shows real v6 statuses.
- Session list + individual revoke (BookMe16): every browser session registered by hashed session id, listed in Security with device/IP/last seen, revocable one by one or all-others; logout deletes the row; bookkeeping can never break auth.
- 58 more controls labelled for accessibility (admin, both POS variants, public forms, chat input).
- Chat "Book Now" falls back to the standalone booking page when the landing page has no booking block.
- Authenticated POST (v2) and PATCH (bookings) rate-limited 120/min per business.
- Tested: new test_31 16/16 + lineage test_16..test_30 all green + PHP lint 277/277 + node --check 14/14. Full report: `docs/FIX_ALL_V1152.md`. Still deliberately not built (see report §H): offline POS, shop online checkout, full translation, SAML, per-branch storefront identity, GST filing; verification still owed: CI run, real-MySQL run, browser pass, live gateway charge.


## 1.15.1 — Fix and implement all (fixable remainder, no migration needed)

- Toasts replace blocking alerts everywhere (shop, meetings, labels, landing builder, review moderation, webhook-apply, POS barcode); meetings share now really copies the link instead of claiming to.
- Operations success keeps its confirmation toast and scroll position across the reload (`bmReloadWithToast`).
- Authenticated write APIs (v11, v15) rate-limited to 120/min per business; DB session timezone aligned to APP_TIMEZONE so cron/reporting follow the app clock.
- Sign out everywhere (Security view, password-confirmed, audited) via a session-version counter; password change already ended other sessions via the password-hash fingerprint — corrected in the report.
- POS and meetings modal inputs labelled for accessibility.
- Tested: new test_30 23/23 + lineage test_16..test_29 all green + PHP lint 276/276 + node --check 14/14. Full report: `docs/FIX_ALL_V1151.md`. Still deliberately not built (see report §H): offline POS, shop online checkout, full translation, SAML, per-branch storefront identity, GST filing, chat-as-booking-flow; verification still owed: CI run, real-MySQL run, browser pass, live gateway charge.


## 1.15.0 — UX stability + flow customization + branding depth (no migration needed)

- Tier 1: new shared `js/bookme-forms.js` on every page (toasts instead of blocking alerts, disable-on-submit against double clicks, one `data-confirm` pattern); Operations views show errors as toasts; unreachable pre-BookingService INSERT block removed from public booking.
- Tier 2: per-service booking questions (6 field types, required/ordering/deactivate) validated and stored inside the booking transaction, rendered on the booking page and landing-page booking block; approval auto-threshold workflow rule; per-store checkout settings (guest checkout, terms acceptance).
- Tier 3: full brand palette (primary/secondary/accent) with live-preview editor + 5 presets, sanitized custom CSS, and business logo + tagline on invoices.
- Tested: new test_29 30/30 + lineage test_16..test_28 all green + PHP lint 276/276 + node --check 14/14. Full report: `docs/UX_FLOW_BRANDING_V115.md`. Standing conditions unchanged (CI run on push, real-MySQL run, browser pass on your machine, own provider credentials).


## 1.14.2 — Production-grade audit over 1.14.1 (no schema change)

- Fixed: anonymous chat messages could be posted into another visitor's conversation — `api/public.php` now requires a supplied chat session to exist and belong to the request's page (400 otherwise), and unknown session ids no longer create orphan messages.
- Fixed: Operations mutations had no audit trail — `BookMe11` now writes `audit_log` rows for journals, expenses, payroll, subscriptions, purchase orders, approvals, deals, branches, stock, warehouses, rates, role permissions and branch assignments (audit failure can never break a mutation).
- Added: subscriptions can now be cancelled — `cancelSubscription()` (active-only, tenant-scoped), `subscription-cancel` API action, and a Cancel button on active rows in the Subscriptions view; billing after cancel creates zero charges.
- Added: 12 indexes on `bm11_*` tables (tenant and join columns), created safely on existing databases.
- Removed: dead `api/v2/handlers/` (9 files, never included by any route or view).
- Tested: new test_28 26/26 + lineage suites test_16..test_27 all green + PHP lint 273/273 + node --check 13/13. Full report: `docs/PRODUCTION_V1142.md`. Verdict: CONDITIONALLY READY (standing conditions: CI run on push, real-MySQL run, browser pass on your machine, own provider credentials).

## v1.14.1 — LTS platform (over SuccezoSuite 1.14.0)

### What changed
- Platform moved to latest LTS/stable lines: MySQL 26.7.0 Innovation → 9.7.4 LTS (CI image + docker-compose MYSQL_IMAGE default), Node 24 → 26 LTS (CI pin + new .nvmrc). PHP stays on the 8.5 line (composer ^8.5, CI 8.5, Dockerfile php:8.5-apache) which resolves to latest stable 8.5.12; PHP has no LTS track.
- Installer text + schema header updated to MySQL 9.7 LTS. No app code, feature, or schema change; no MySQL-26-specific SQL exists in the codebase.
- Migration warning added to UPGRADE.md: never attach an existing data directory across tracks — dump and restore into a fresh 9.7 instance instead. CI run on push is the verification for this release (no MySQL available here).

### Tests
- New test_26 (LTS pins) + PHP lint + node --check. Browser + MySQL suites run in CI.

## v1.14.0 (SuccezoSuite) — Rebrand of BookMe V1.14 + dependency updates + cleanup

### What changed
- Product renamed BookMe → SuccezoSuite: APP_NAME, default site-name fallbacks, installer, mailer/notification defaults, TOTP issuer, manifest name + PWA icons (renamed to succezosuite-icon-*), Succezo logo at assets/succezo-logo.png as tab icon, default accent Royal #1E4FD8. Saved business names always win; no data renamed.
- Node devDeps updated and lockfile regenerated, assets rebuilt (npm run build verified): playwright 1.56.1→1.64.1, @axe-core/playwright 4.10.2→4.14.0, @fortawesome/fontawesome-free 6.4.0→6.7.2 (local + CDN pins unified), tailwindcss 3.4.17→3.4.19, web-vitals 5.1.0→6.2.3 (onLCP/onCLS/onINP verified). CDN chart.js 4.5.0→4.6.1 with recomputed SRI hash. CI: actions/checkout@v5, actions/setup-node@v5, Node 24.
- Held majors, documented in README: Tailwind v4 (breaks config-file build + safelist), Font Awesome 7, FullCalendar 7.
- Cleanup: removed exact duplicates config/database.php and nginx-vps.conf; renamed bookme-nginx.conf → succezosuite-nginx.conf; docs organised into docs/ (current) + docs/history/ (BookMe release history); root now holds only README, CHANGELOG, UPGRADE, DEPLOY. node_modules never shipped.
- No schema change, no feature change; internal identifiers (bm*_tables, BookMe* classes, bookme.* assets/keys, BOOKME_* CI vars) intentionally kept for upgrade compatibility.

### Tests
- 35/35 test_25 (new, rebrand + versions + organisation) + 34/34 test_24 logic rerun against the renamed tree + PHP lint + node --check. Browser suites run in CI (playwright browsers not installed here).

## v1.14.0 — SEO + production-grade remediation (one pass over V1.13)

### What changed
- Cron now bills subscriptions on schedule (step 7, per admin, failures isolated); charges stay 'due' only, never auto-paid.
- All 51 visible inputs/selects in the Operations views, Reports, and Customer Portal now carry aria-labels (placeholder-only controls had no accessible name); portal wrapped in a <main> landmark.
- Admin layout, login, and 2FA pages now carry a robots noindex meta in addition to the global header and robots.txt disallows; robots.txt also disallows /portal.php.
- Storefront footer now links the Customer Portal (it was an orphan page with no inbound link).
- Modern topbar gets a solid background fallback before its color-mix declaration for older browsers.
- No new tables, no schema change, no business logic rewritten; diff vs V1.13 is exactly 16 files.

### Tests
- 34/34 test_24 (new) + all earlier suites (10+17+16+20+30+33+17+23) + PHP lint on 283 files + node --check. Full report: SEO_PRODUCTION_V114.md.

## v1.13.0 — Modern, elegant, responsive UI (design layer only)

### What changed
- New design system `css/bookme-modern.css` + `js/bookme-modern.js`, injected exactly once into every HTML document by `appearance_document()` using the same guarded pattern as V1.5 — admin, POS, login, 2FA, public pages, shop, and portal all get it from the same place. No view logic, endpoint, or business rule was changed; if these two files fail to load, the app looks like V1.12 and works identically.
- Responsive for all screens: phone-first base styles (<640px), tablet (640-1023px), desktop (>=1024px), wide (>=1440px, centred max-width). Fluid type via `clamp()` — never tiny on phones, never oversized on desktop.
- Real mobile navigation: the old Menu button toggled a `hidden` class on a flex sidebar (cramped, no backdrop, no close on navigation). It is now a proper off-canvas drawer with a backdrop, closing on link click, Escape, backdrop tap, or resize to desktop. Desktop sidebar collapse is unchanged.
- Responsive tables: on phones, wide admin tables become elegant card rows with column labels (labels are copied from `<th>` by JS into `data-label`); on tablets they scroll horizontally in a rounded, shadowed wrapper.
- Responsive forms: form rows stack vertically on phones, inputs go full-width, and buttons/inputs meet a 44px touch target. Multi-column grids collapse to a single column on phones.
- Elegant, professional finish: soft consistent shadows and 16px radii on cards, refined focus rings on every interactive element (keyboard-visible), sticky glass topbar, fluid headings with tight letter-spacing, system font stack, and `-webkit-font-smoothing`.
- Dark theme, reduced motion, and print are all respected: dark surfaces soften shadows instead of inverting harshly; `prefers-reduced-motion` disables transitions; print hides sidebar/topbar and strips shadows.

### Flow & function check (full audit, not just the new layer)
- All 42 allowed admin views resolve to real files; every nav item is in the allowed list.
- Every `fetch()`/API target referenced from views and JS was checked: all resolve (including `/api/settings`, which the router maps to `api/all-api.php` — verified, not assumed missing).
- Every entry page carries a viewport meta, including the shop (via its storefront template) and POS (via the shared layout).
- No form in any admin view lacks a submit button.
- Regressions below all pass, so no flow was broken by the redesign.

### Deliberately NOT changed
- No view logic, query, endpoint, or business rule was touched for looks. Views with their own inline styles keep their own look where the design layer does not reach them.
- No live browser rendering test on the owner's machine (standing limit): verification is by injection tests, CSS/JS syntax checks, and the flow audit above. The GUI should be eyeballed on a real phone, tablet, and desktop from the zip.


## v1.12.0 — Gap-fix & professional wiring (over V1.11)

### Wiring gaps closed (V1.11 features that were API-only or dead ends)
- Bookings now accept a branch: `BookingService::create()` validates the branch against the business and records `branch_id`, falling back to the plain insert on a database without the migration so bookings never fail for a missing column.
- Branches view: branch-stock form and warehouse transfer form (previously API-only).
- Subscriptions view: purchase-order creation form, per-order Receive buttons, and a subscription-charges list with Create-invoice buttons.
- Pipeline view: deal Won/Lost buttons and approval Approve/Reject buttons (decisions were previously API-only).
- Accounting view: live GST summary for the current month and a currency converter form.
- Reports view: saved reports are now runnable (previously they could only be saved and listed) via a new `report-run` action covering revenue, bookings, inventory, and deals.
- Subscription charges can now become real invoices (`charge-to-invoice`, atomic due-only claim — a charge cannot be invoiced twice).
- Branch scoping is now enforced in the v11 API: staff-role logins with branch assignments see only their assigned branches in listings and reports.

### Validation gaps closed
- Branch stock, warehouse transfers, and purchase orders now reject products that do not belong to the business (previously any product id was accepted).
- Journal lines must reference a real account in the business's chart (previously any code was accepted).
- Expenses with a branch id now validate the branch; payroll items now validate the staff member.
- Purchase-order receipt now validates every item's product BEFORE claiming the order, so a PO with a deleted or foreign product fails cleanly instead of marking the order received while its stock never moved.

### Professional polish
- Every Operations view now has working forms and action buttons for its own features — no feature is reachable only by hand-calling an API.
- Consistent empty states and plain-language explanations of what each feature does and does not do (e.g. charges are 'due' until paid, GST is a summary not a filing).

### Deliberately NOT changed
- BookMe's login model is one account per business, so per-user branch assignment applies to staff-role logins with assignments under their own id; a full org-wide staff hierarchy under one business admin is a deeper auth-model change and was not faked.
- Offline POS, webhook auto-apply, full server-side translation, and shop online checkout remain as stated in V1.11 (separate builds / own credentials required).


## v1.11.0 — Advanced business operations (Tier 1, Tier 2, Tier 3)

### Tier 1
- Multi-location: branches (create/list, per-branch stock, per-branch booking report) in `views/branches.php` + `api/v11.php`. Bookings gain a `branch_id` column via `database/schema_1_11.sql`; without it the report degrades to zero counts, never an error.
- Accounting: double-entry journals (unbalanced entries rejected, never auto-fixed), chart of accounts, trial balance (tenant-isolated — joins go through the entry, not just the account code), P&L, balance sheet with a balanced check, expenses, in `views/accounting.php`.
- Payroll: attendance + payroll runs where net pay is always computed server-side (base + overtime - deductions) and can never go negative, in `views/payroll.php`.
- Subscriptions & online payments: subscriptions with weekly/monthly/yearly billing runs that record charges as 'due' (never 'paid' — no money moves without a real payment), in `views/subscriptions.php`. Online payment initiation uses the business's own Razorpay keys from Settings and returns `provider_not_configured` without them, recording nothing.

### Tier 2
- Procurement: purchase orders (draft -> received) whose receipt is atomic (double-receive rejected), increases BOTH product stock columns (the V1.4 sync rule), and records a Purchases expense.
- Warehouses: warehouse stock + transfers in one transaction, with an insufficient-stock rejection; transfers cannot target the same warehouse.
- Approvals: generic approval requests (discount/refund/expense/price change/purchase order) with an atomic pending-only decision — the second decision reports already-decided instead of overwriting.
- CRM pipeline: deals (lead/qualified/proposal/negotiation/won/lost) with won/lost terminal, plus a probability-weighted forecast, in `views/pipeline.php`.
- Forecasting & reports: revenue forecast from paid invoices (monthly totals, average + linear-trend next month) and saved report definitions.

### Tier 3
- Multi-currency: stored rates per business + conversion that throws on a missing rate instead of silently using 1:1.
- Granular access: custom role permission definitions + per-user branch assignment, enforced in the v11 APIs; existing module guards are unchanged (fail-closed).
- GST: monthly GST summary (taxable value, tax, invoice count) — a summary for filing, not a filing (filing needs the government's API and the business's GSTIN, which the app does not hold).
- Customer portal: public `/portal.php` — email + phone must BOTH match, and only that customer's own bookings and invoices are returned, so records cannot be enumerated.
- PWA/offline POS: NOT built. Caching the POS page would serve stale prices and stock; true offline POS needs an IndexedDB queue with sync-conflict handling, which is a separate build. The service worker still caches static assets only, deliberately.

### Technical notes
- All new state is in `bm11_*` tables created on demand by `BookMe11::ensureTables()`; existing modules are untouched.
- Upserts are portable (INSERT with a duplicate-key fallback to UPDATE) after the first version's MySQL-only `ON DUPLICATE KEY UPDATE` was caught failing on SQLite during testing.
- New admin views: Branches & Warehouses, Accounting, Payroll, Pipeline & Approvals, Subscriptions & Procurement (new Operations nav group).


## v1.10.0 — Remaining-issues fix

### Fixed (V1.9 remaining P3s, all closed)
- Booking state machine: `BookingService::allowedTransitions()` now defines the full machine (pending -> confirmed/completed/cancelled/no_show; confirmed -> completed/cancelled/no_show; completed/cancelled/no_show terminal) and is enforced in `api/bookings.php` (409 on an invalid move), `complete_booking_lifecycle()`, the enhancements cancel endpoint, the customer manage-link cancel, and rescheduling (terminal bookings can no longer be rescheduled). A cancelled booking is corrected by creating a new booking, not by resurrecting the cancelled one.
- Fake success on missing rows, everywhere it was live: shop product/category/coupon deletes and updates, and the v2 landing-page soft-delete now return 404 for a missing record. Updates use an existence check, not rowCount, so a no-op update (same value) does not falsely 404. `update_order` was corrected the same way (V1.9 used rowCount there).
- WhatsApp retry ladder: failures now back off exponentially (2, then 4 minutes) and become terminal only on the 3rd failure; unconfigured-provider rows back off 15 minutes instead of retrying every cron run; pre-ladder failed rows with attempts < 3 are recovered once. New migration `database/schema_1_10.sql` adds `retry_at` (fresh installs include it in `schema_v4.sql`); without it the old behaviour is kept, never broken.
- Referential integrity: the schema still has no FKs by default (adding them blindly to a database with orphans fails and can lock tables), but it is now closable — `scripts/check-integrity.php` reports orphan counts for 13 relations without changing anything, and `scripts/add-foreign-keys.php` refuses to alter anything while orphans exist (dry run by default; `--apply` adds 12 FKs one by one, each reported as added/exists/failed, with RESTRICT / SET NULL / CASCADE chosen per relation).
- Backup restore safety: a file containing even one disallowed statement now aborts the whole restore (previously disallowed statements were skipped while the rest still applied, leaving a half-restored database), and a safety backup of the current database is written to `backups/` first — the restore aborts if that write fails.

### Found while fixing the above (P1)
- Shop category and coupon edits never worked: `update_category` and `update_coupon` bound one parameter too few (`WHERE id=? AND admin_id=?` with only the id bound). With the app's `ATTR_EMULATE_PREPARES=false` this errors on MySQL native prepares and silently updates 0 rows elsewhere — the admin UI reported success while nothing changed. Both now bind `admin_id` and 404 on a missing record.

### Deliberately NOT changed (and why)
- Webhook application stays manual/explicit: auto-applying payment webhooks without human review would let a forged-but-verified-looking event move money state; the explicit, amount-matched, idempotent apply flow is the safe design, not a gap.
- Shop checkout stays cash-on-delivery: online checkout is a gateway-redirect build requiring the business's own live Razorpay/Stripe credentials, not a bug fix, and no credentials were supplied.
- Full server-side translation stays out: it is a per-view migration of every sentence, not a fix; the JS sidebar/common-words layer is unchanged.
- Live calendar/Razorpay/FX still need the business's own OAuth connection / live keys; without them each reports not-configured rather than a fake success.
- Backup restore is still not atomic for DDL (MySQL commits DDL implicitly) — that is a database engine fact, not something app code can change; the V1.10 validate-first + safety-backup changes are the correct mitigation.


## v1.9.0 — Production-grade audit

### Fixed
- Order status updates accepted any string, including `confirmed` — a value the shop UI offered but the orders ENUM does not contain, so the update failed in strict MySQL mode. `update_order` now whitelists status (pending/processing/shipped/delivered/cancelled/refunded) and payment_status (pending/paid/failed/refunded) per the schema, returns 404 for a missing order instead of `updated: true`, and 400 when nothing is supplied. The UI now offers `refunded` instead of the invalid `confirmed`.
- Order deletion also returned `deleted: true` for a missing order; it now 404s.
- Theme apply via the v2 API duplicated services on every re-apply (the same bug fixed for the Themes view in V1.7) and leaked the raw exception message on failure. It now skips existing same-name services and returns a generic error with the detail logged.
- Cron appointment reminders were not idempotent: every cron run inside the reminder window inserted another notification and re-sent the WhatsApp message. `cron_notify()` now returns true only for a newly recorded reminder (dedupe key: admin + reminder kind + deterministic message), and WhatsApp is sent only then; counts now report new reminders.
- WhatsApp queue had a double-send race: two concurrent workers could pick the same queued row. Rows are now atomically claimed (queued -> sending, only the claiming run sends), stale claims older than 30 minutes are reclaimed, and unconfigured rows return to queued. New migration `database/schema_1_9.sql` adds the `sending` ENUM value and `claimed_at` column (fresh installs already include them in `schema_v4.sql`); on a database without the migration the claim fails soft and the previous behaviour is kept rather than breaking the queue.

### Verified, not changed (with evidence)
- Authentication: rate-limited login, 5-attempt lockout, rehash on login, session regeneration, 2FA pending state, password reset invalidating API tokens and 2FA.
- Authorization: `guard_api_authority()` + `account_can_access()` enforce roles server-side; shop admin actions are admin-scoped, public actions are cart/checkout only.
- Uploads: `MediaLibrary` validates MIME against extension, sanitizes SVG (allow-listed tags/attributes, no external refs), uses random filenames in per-owner hash directories with 0600 permissions, and rolls back the file on DB failure.
- Transactions: shop checkout (stock, coupon, order, cart clear) and billing (invoice + payments) run in transactions with savepoint nesting; booking creation serializes per owner with `FOR UPDATE`.
- Webhooks: Razorpay/Stripe signatures verified (hash_equals, 300s Stripe tolerance); verified events are logged, never auto-applied to orders.
- Secrets: no hardcoded production secrets found; only `.env.example` ships.
- Error handling: API catch blocks log internally and return generic 500s (the one raw-message leak in themes apply is fixed above).

### Known limits (not changed)
- The schema has no foreign keys; adding them to an existing database could break existing data, so referential integrity stays application-enforced.
- Wildcard CORS on several APIs was assessed, not removed: session-cookie responses are not readable cross-origin under `*`, writes are CSRF-guarded, and public catalog reads may be embedded on a business's own site.
- Other delete endpoints still return success for an already-missing row (idempotent-delete pattern); only the business-critical order endpoints were tightened.
- No E2E browser run on Vu's machine (same standing limit as all versions); GUI journeys run from the zip on his machine.


## v1.8.0 — SEO + technical remediation

### Fixed
- Central 404 handling: new `Seo::notFound()` (correct 404 status, `noindex, nofollow` header + meta, Home link) now used by the router, public landing/legacy pages, the home page and all shop product/category/pagination 404s — no more soft 404s or bare-text errors.
- Shop canonicals no longer include search/sort parameters (faceted duplicates); `?page=1` now 301-redirects to the clean listing, and pagination page 1 links to the clean URL.
- Sitemap now excludes AI-sourced landing pages that lack a recorded human review/sources (defense in depth for the publish-time AI gate) and deduplicates paths.
- Robots.txt now disallows `/pos/`, `/public/pos/`, `/verify-2fa.php` and explicitly allows `/css/`, `/js/`, `/assets/`, `/uploads/`.
- Booking form and POS session pages are now explicitly noindex (meta + header); they are utility pages, not indexable content.
- `.htaccess` and nginx now add HSTS (HTTPS only), Permissions-Policy, static-asset Cache-Control (7 days, no immutable flag since not all assets are fingerprinted) and image/JSON expiry; gzip/brotli were already present.
- Cart images now carry alt text and dimensions; landing form inputs and the public chat input now have accessible labels; the legacy public page preconnects to its CDN stylesheet host.
- Pagination, breadcrumbs, single-H1 rule, OG/Twitter/JSON-LD, HTTPS redirect and CSP/HSTS in `config.php` were verified already present and left untouched.

### Not changed (verified, not assumed)
- No hreflang: the app is not multilingual (the sidebar switcher is UI-only, not separate language URLs).
- No fake structured data, no artificial pages, no noindex used to hide broken pages — every 404 above is a real missing resource.
- No CSP tightening beyond the existing policy in `config.php`: the app legitimately uses inline scripts/styles, so a stricter policy would break functionality.
- Analytics: no credentials invented; existing GA/Clarity hooks in `Seo::head()` only fire when the business configures a real measurement ID.


## v1.7.0 — Fix-all audit

### Fixed
- Shop review moderation was unscoped: any logged-in admin could list, approve or delete any business's product reviews. Now all three are scoped through the review's product (`products.admin_id`), returning 404 for other businesses' reviews.
- Shop checkout stock updates and the coupon use-count update are now admin-scoped as well (defense in depth; the values already belonged to that checkout's store).
- Ticket replies (`api/v2/handlers/marketing.php`) no longer touch a ticket that is not the admin's; other handlers there were already scoped.
- Shipments create never ran: the form posts `action=create` in the body but the API only read `$_GET['action']`, so it returned the endpoints list with `success: true`. The API now reads the POST action too.
- Payment Gateway Settings never saved: the form posted to a non-existent `/api/settings/update` with an empty CSRF token (`$_SESSION['csrf_token']` is never set; the real token is `$csrfToken`). It now PUTs JSON to the existing `/api/settings` endpoint with the real token, and reports failures instead of silently doing nothing.
- Shipments forms sent the same empty CSRF token; both Payments and Shipments forms now use `$csrfToken`.
- Industry Themes page was a dead screen: the view exists but was not in `admin.php`'s allowed views (404). It is now listed, its apply action now verifies CSRF, its service insert used a `status` column that does not exist on `services` (now `is_active`), and re-applying a theme no longer duplicates its services.
- `Landing::update()`/`delete()` now accept an optional admin id for scoping (no existing caller changed).
- Campaign final status update is now admin-scoped as well.


## v1.6.0 — Missing-function audit

### Fixed
- Added missing PHP functions: `csrf_field()`, `upsert_setting()`, `complete_booking_lifecycle()`, `render_block_editor()`, `render_team_section()` (see MISSING_FUNCTIONS_V16.md).
- Legacy `pages/*.php` screens now bootstrap via `views/_init.php` so `$pdo`/`$user` exist when opened directly.
- Form Builder "New Form" button and Edit buttons now open a working create/edit modal (was dead).
- Landing Builder SEO tab and Save SEO button now work, and saved blocks can be selected/deleted again (`selectBlock`/`deleteBlock` aliases).
- Verified by tokenizer scan: no other app function, class, or JS onclick handler is missing; remaining flagged names are PHP extension functions (curl/mbstring/gd/xml) already reported by Business 360's system check.


## v1.0.0 — Security Hardening & Deploy Ready

### Added
- Centralized `security_guard.php` with `guard_api()` and `guard_public_booking()`
- All 21 API endpoints now protected with CSRF tokens and rate limiting
- HMAC signature verification for public booking endpoints
- Input sanitization via `clean()` helper (string, int, email, url, phone, slug, hex, date, datetime, time, json)
- Audit logging for all auth failures and CSRF violations
- Apache `.htaccess` with security headers
- Nginx `bookme-nginx.conf` with CORS and security configs
- Docker Compose setup for 1-click deployment
- `.env.example` for environment configuration
- Complete `SETUP.md` with 4 deployment methods
- Public landing page `index.php` with hero, services, booking form, contact form
- Login page `login.php` with rate-limited authentication
- Account lockout after 5 failed attempts
- Installation wizard documentation

### Security
- State-changing API endpoints require valid session + CSRF token OR API key
- Public booking forms rate-limited to 30/min per IP, 200/hour hard limit
- Session cookies: HttpOnly, SameSite=Lax, strict mode enabled
- No API keys or credentials hardcoded in source

### Deployment
- Shared hosting: Upload + run install.php
- VPS/Cloud: Nginx/Apache + MySQL + PHP 8.2
- Docker: `docker compose up -d`
- Local: XAMPP/WAMP/MAMP supported

### Required
- PHP 8.0+
- MySQL 8.0+ / MariaDB 10.5+
- PDO MySQL, cURL, mbstring, GD extensions

## v3.0.0 — 3D Motion + Deeper Modules (see UPGRADE_V3.md)
- Added 3D motion design system (css/bookme-3d.css, js/bookme-3d.js): tilt cards with glare, animated gradient orbs, scroll reveals, counting KPIs, 3D buttons, booking step progress, Ctrl/Cmd+K module search, motion toggle honouring prefers-reduced-motion. Wired into admin layout, POS and the public homepage.
- Added Experience Studio admin view (views/experience.php): live v3 stats, colour presets, waitlist form, waiting-list and pending-review lists.
- Added deeper modules via includes/bookme-v3.php + api/enhancements.php + database/schema_v3.sql (additive tables): waitlist, smart slots, service add-ons, packages/credits, customer notes, loyalty, approval-held reviews, deposit calculator, reschedule/cancel reason history.
- Dashboard now shows waitlist / pending reviews / average approved rating / loyalty customers alongside the existing KPIs.

## v4.0.0 — Deeper Depth for Every Module + Modern Features (see UPGRADE_V4.md)
- Added Growth Hub admin view, BookMeV4 logic (includes/bookme-v4.php), api/v4.php, 17 new tables (database/schema_v4.sql): recurring series, group capacity, cancellation policy, check-in codes, ICS export, landing SEO score + A/B variants + version snapshots, chat routing + CSAT, WhatsApp template validation + queue, meeting join window + timezone conversion, gift cards, bundle/variant pricing, split payments, loyalty redemption, held carts, cash drawer, RFM, lead scores, instalments, aging/dunning, referrals, abandoned carts, leave + shift overlap + overtime, UTM + funnel, form conditional logic + spam score, FEFO batches + stock forecast, webhook HMAC + retry ladder, moving averages, notifications + audit.
- Added installable PWA (manifest.webmanifest + sw.js caching static assets only), 3D flip cards and progress rings, dashboard Next Best Actions. Existing coupons, purchases, movements and dark theme were audited and deliberately not duplicated.

## v5.0.0 — System-Wide Gap Fix (see UPGRADE_V5.md)
- Audit-first: found 5 blank admin pages, a hardcoded-$0 Payments page, data-level-only review approval, A/B with no winner, a write-only WhatsApp queue, a dead "Write a review" button, and industry templates that only set one setting — all fixed, additive only, no new tables.
- New: includes/bookme-v5.php + api/v5.php (review moderation state machine, A/B winner with 30-view guard, 12 business presets with idempotent service seeding, tax/GST/currency calculators, WhatsApp queue worker, business health, CSV/JSON exports), scripts/wa-queue-worker.php + cron step, real Finance/Marketing/Resources/Tools/Team/Payments views, Experience Studio Approve/Hide, Growth Hub A/B + WhatsApp panels, storefront review form, dashboard health card, sidebar language switcher (en/hi/es, sidebar labels only), focus-visible + print CSS.

## v6.0.0 — High-End Integration Layer, Additive Only (see UPGRADE_V6.md)
- Non-damage proof: diff vs v5 shows only 2 existing files changed by wiring lines (admin.php allowedViews, layout.php nav + CSS) and 5 new files; no v2–v5 logic, table or flow was edited or hooked into.
- New: includes/bookme-v6.php + api/v6.php + views/integrations_plus.php + database/schema_v6.sql + css/bookme-v6.css: 12 providers (webhook/Zapier/Make, Slack, Twilio SMS, Google/Outlook calendar, Razorpay/Stripe verification, Shiprocket/Delhivery tracking, CRM webhook, Sheets CSV, analytics snippets), signed event dispatcher with delivery log, explicit one-record sync, Slack/SMS tests, no-OAuth calendar links + OAuth readiness check, log-only payment webhook receiver (verified or 401, no order mutation), shipment tracking links + status mapper, masked secrets, legacy integrations read-only report.

## V1.1.0 — Merged Professional Release (see RELEASE_V1.1.md)
- Merged lineage v3 + v4 + v5 + v6 into one versioned release (APP_VERSION 1.1.0, VERSION file).
- New: Business 360 view + api/360.php + includes/bookme-360.php (bookings, customers, money as separate lines, top services/products, stock, team, marketing, integrations, health, system check, 8-step setup checklist), OAuth connect links in Integration Hub, professional cleanup (.env with original dev values and backups/config.php.bak removed; .env.example remains).
- No existing table altered; V1.1 adds no new tables beyond v6's bm6 tables.

## V1.2.0 — Feature Inventory & Gap-Fix Release (see FEATURES_AND_GAPS.md)
- Fixed (with evidence): bookings view cross-tenant leak (now admin-scoped), legacy sync_calendar (wrong columns + fatal PDO pattern + false synced counts), send_reminder (fatal $pdo->fetch + wrong columns), cron reminders (undefined functions + Error not caught + wrong windows, so steps 2-6 never ran), Team locked to super_admin only, bookings list API deleted_at column that does not exist, overdue invoice counts (status vs payment_status), dashboard revenue (paid_amount, not paid_at totals), missing Notifications screen, customer export missing name-matched reviews, language dictionary gaps.
- New: views/notifications.php, FEATURES_AND_GAPS.md with full feature list and remaining honest limits.
- Remaining (not hidden): full-app translation, live gateway/FX, API calendar sync needs OAuth token, full DB backup UI, 2FA, audit-log UI, no auto webhook mutation (deliberate).

## V1.3.0 — Remaining-Gap Release (see FEATURES_AND_GAPS_V13.md)
- New: TOTP 2FA (Security view + verify-2fa.php + backup codes, password reset disables 2FA audited), Audit Log view (filter, pagination, CSV), Backup & Restore (SQL download via api/backup.php, password+confirmation restore with CREATE/INSERT/REPLACE whitelist, 20MB cap), live calendar sync (api/v13.php calendar-sync via OAuthConnections token, Google + Microsoft), live FX rates (api/v13.php fx-live, public API with admin-rate fallback), Razorpay live gateway check, explicit webhook approval (amount-matched, idempotent, atomic claim) in Integration Hub, translation expanded to common admin words (still JS-based, not full server-side translation).
- Files: includes/bookme-13.php, database/schema_1_3.sql, views/security.php, views/audit.php, views/backup.php, verify-2fa.php, api/v13.php, api/backup.php; wiring in admin.php + layout.php; login/auth 2FA pending flow.

## V1.4.0 — Flow / Operation Gap-Fix Release (see FEATURES_AND_GAPS_V14.md)
- Fixed: meetings schedule fatal (reused INSERT statement, wrong notify, all-admin email), meetings start fatal PDO + unscoped start/reschedule, bookings list V1.2 regression (deleted_at filter restored — column exists), shipments invoices dropdown unscoped, resources count (join via resource_rooms), notifications without admin_id (invisible in-app) + form submissions emailed to all admins, team schedules/time_off ownership, resource booking ownership, shop category parent-clear unscoped, WhatsApp send_reminder unscoped, dual stock columns (POS stock_quantity vs shop stock) now synced on every write + one-time MIN sync action, booking service dual-flag requirement, audit CSV now exports full filtered set.

## V1.5.0 — System-wide modern UI (see UI_V15.md)
- New layer css/bookme-ui.css + js/bookme-ui.js, injected once into every HTML document via appearance_document() (admin, POS, login, 2FA, public). Sidebar icon chips + active gradient glow, collapsible sidebar (persisted), glass topbar + gradient title + Jump-to ⌘K button, card lift/shadows, gradient button families with press physics, softer inputs, wrapped tables, page-enter stagger, reusable .bmu-* components, dashboard quick-action chips, login gradient bar. Dark mode via existing --ui-* tokens, reduced-motion and print respected. No original stylesheet or view logic edited; appearance-policy test still passes 7/7.
