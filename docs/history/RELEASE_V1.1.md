# BookMe V1.1 — Merged, Professional, Full-Function Release

## What "merged" means here, precisely

V1.1 is **not a rewrite and not a renamed v6 zip**. The v3 → v6 builds were
already cumulative (each was copied from the previous one), so v6 already
contained v3 + v4 + v5 + v6. V1.1 consolidates that lineage into one clean,
versioned release and adds the missing top layer. The lineage, kept as
history in this folder:

- **v3 (3D / motion)** — tilt + glare cards, gradient orbs, scroll reveals,
  counting KPIs, command palette, motion toggle, Experience Studio,
  waitlist, smart slots, add-ons, packages/credits, customer notes, loyalty,
  held reviews, deposit calculator, reschedule/cancel history.
  (`UPGRADE_V3.md`, `includes/bookme-v3.php`, `api/enhancements.php`,
  `database/schema_v3.sql` — 9 tables)
- **v4 (deep modules)** — Growth Hub, recurring series, group capacity,
  cancellation policy, check-in, ICS, landing SEO / A-B / versions, chat
  routing / CSAT, WhatsApp queue, meeting join window / timezone, gift
  cards, bundles / variants, split payments, loyalty redemption, held
  carts, cash drawer, RFM, lead score, instalments, aging / dunning,
  referrals, abandoned carts, leave / shift / overtime, UTM / funnel,
  form conditions / spam, FEFO / stock forecast, webhook HMAC / retry,
  notifications / audit, PWA, 3D flip cards / progress rings, Next Best
  Actions. (`UPGRADE_V4.md`, `includes/bookme-v4.php`, `api/v4.php`,
  `database/schema_v4.sql` — 17 tables)
- **v5 (system-wide gap fix)** — the 5 blank admin pages filled with real
  data, Payments un-hardcoded, review Approve/Hide, A/B winner, WhatsApp
  queue worker + cron, shop review wired, industry presets that actually
  seed services, business health, CSV/JSON exports, tax/GST/currency,
  sidebar language (en/hi/es, labels only), focus + print CSS.
  (`UPGRADE_V5.md`, `includes/bookme-v5.php`, `api/v5.php`, no new tables)
- **v6 (integration layer, no-damage)** — Integration Hub with 12
  providers, signed event dispatcher with delivery log, explicit
  one-record sync, Slack/SMS tests, no-OAuth calendar links + OAuth
  readiness, log-only payment webhook receiver, shipment tracking links
  + status mapper, masked secrets, legacy read-only report.
  (`UPGRADE_V6.md`, `includes/bookme-v6.php`, `api/v6.php`,
  `views/integrations_plus.php`, `database/schema_v6.sql` — 3 tables)

## What is new in V1.1 itself

1. **Business 360** — Admin → Business 360 (`views/business360.php`,
   `includes/bookme-360.php`, `api/360.php`): bookings by status / today /
   this month, customers + new in 30 days, money as three *separate* lines
   (invoices paid, orders paid, payments completed — never summed, to
   avoid double-counting), top 5 services, top 5 products, stock, team,
   marketing, reputation, integrations, v5 health, recent bookings, and
   a system check (PHP version + extensions). Every metric degrades to
   0 / [] if its table is missing, so the page never 500s on a partial DB.
2. **Setup checklist** — 8 steps checked against real settings and counts
   (identity, currency/timezone, service, staff, first booking, payment,
   WhatsApp, landing page) with a completion percentage and a link to
   fix each step. This is what makes V1.1 usable for *any* kind of
   business on day one, not just for the business type it was demoed with.
3. **OAuth connect links** — the Integration Hub now links directly to
   the app's own `/api/google/auth.php` and `/api/microsoft/auth.php`
   flows (previously it told you to complete OAuth without saying where).
   API calendar sync still needs that token; the Hub's readiness check
   says so plainly.
4. **Professional cleanup** — version is now `1.1.0` in one place
   (`config/config.php` `APP_VERSION`, shown in the login footer and the
   API index), a `VERSION` file, and two shipped files removed:
   - `.env` — it contained the original author's development values
     (database passwords, URLs, SMTP host). It is **not** shipped in
     V1.1; copy `.env.example` to `.env` and fill in your own. The app
     falls back to its installer configuration when `.env` is absent.
   - `backups/config.php.bak` — an old config backup that does not
     belong in a release.
   - Stale test-result JSON files in `tests/` (results, not code).
5. **Consolidated install** — see below. No other existing file was
   rewritten for V1.1 beyond version branding, the two new-view wiring
   lines (admin allowed list + Business 360 nav item), and this document.

## Full 360 analysis — what it covers, module by module

Bookings, customers, finance (invoices, orders, payments, receivable,
overdue), inventory (low/out of stock), team (staff, services, leave),
marketing (pages, coupons, referrals, waitlist, reviews, rating),
integrations (v6 configured/verified, legacy rows, delivery
success/failure), business health (v5 checks with fix links), and system
(PHP + extensions). If a number looks wrong, it is traceable: each
section links to the module it came from.

## Gap audit for V1.1 — fixed, and what is still honestly limited

| Gap | Status |
|---|---|
| Blank admin pages, hardcoded Payments | Fixed in v5, kept in V1.1 |
| Review approval, A/B winner, WhatsApp queue, shop review, presets | Fixed in v5, kept in V1.1 |
| Integrations unverified / "encrypted" claim, broken calendar sync | Fixed by v6's verified statuses, delivery log, readiness check; V1.1 adds the OAuth links |
| No whole-business view, no setup checklist | **Fixed in V1.1** (Business 360) |
| No single merged version | **Fixed in V1.1** (this release, `VERSION` = 1.1.0) |
| Shipped dev `.env` + config backup | **Fixed in V1.1** (removed, see §4) |
| Full-app translation | Still sidebar labels only (en/hi/es). The rest of the app is English; a full translation is a separate migration, not a switcher |
| Live payment gateway / live FX rates | Still needs your own credentials / rate. Nothing in V1.1 pretends otherwise |
| Google/Microsoft API calendar sync | Still needs a real OAuth token. Calendar *links* work without one |
| Full database backup | Exports are CSV/JSON data, not a backup. Use mysqldump + uploads for a full backup |
| CRM as a certified app, Sheets API write | Still generic webhook / CSV respectively, as stated in v6 |

## Install / upgrade

**New install:** follow the existing installer / `SETUP.md`, then run
`database/schema_v3.sql`, `database/schema_v4.sql` and
`database/schema_v6.sql` once (in that order). Copy `.env.example` to
`.env` and fill in your own values — do not reuse anyone else's.

**Upgrade from v6:** replace files, keep `config/db.php`, uploads and
your database, then run `database/schema_v6.sql` only if you have not
already (v3/v4 schemas are unchanged from v6). Your v6 integrations,
v5 health data and v3/v4 data are untouched — V1.1 adds tables, it does
not alter existing ones.

**After install, in order:** Admin → Business 360 (finish the 8-step
checklist) → Admin → Industry Templates (apply your business preset) →
Admin → Integration Hub (configure, Test, then Sync one record) →
Admin → Experience Studio (approve pending reviews).

## For all kinds of business

Bookings + shop + POS + invoices + inventory + staff + landing pages
are generic; the 12 industry presets (retail, restaurant, pharmacy,
grocery, salon/spa, electronics, fashion, cafe, education, hospital,
real estate, service center) seed starter services without deleting
yours. A business type not in that list works the same way — the
checklist and Business 360 do not assume a business type.
