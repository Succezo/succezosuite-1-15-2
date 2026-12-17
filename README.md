# SuccezoSuite 1.14.0

SuccezoSuite is a self-hosted PHP booking, shop, POS, CRM and business-operations
platform — the former BookMe V1.14, rebranded under Succezo. Same application,
same database, same features; only the product name, default brand strings and
the Succezo logo/favicon changed. Version numbering continues from BookMe
(V1.14 → SuccezoSuite 1.14.0), so there is no new major version and no
migration to run for this release.

## What it does

Booking engine, landing-page builder, chat wizard, WhatsApp, meeting scheduler,
admin workspace, e-commerce shop, CRM & finance, team & HR, marketing,
integrations, form builder, inventory, reports, POS, payments, shipments —
plus advanced operations: branches & warehouses, double-entry accounting,
expenses, payroll, subscriptions, purchase orders, approvals, deals pipeline,
forecasting, multi-currency, GST summary and a customer portal.

## Requirements

- PHP 8.5 with pdo_mysql, mbstring, curl, fileinfo, openssl, gd, dom, json
  (latest stable 8.5.12, incl. the Oct 2026 security release; PHP has no LTS
  track, so the current stable branch is the LTS-equivalent choice)
- MySQL 9.7 LTS (9.7.4) — see the migration warning in `UPGRADE.md` before
  moving an existing database to it
- Node 26 LTS + npm — only for building assets and running browser tests,
  never for running the app itself (`.nvmrc` pins 26)

## Install (new site)

1. Copy the package to your web root (the repository root is the web root).
2. Create an empty MySQL database and configure `config/db.php`
   (or `.env` — see `.env.example`).
3. Open `/install/` (aliases `/install.php`, `/installer.php`,
   `/bookme_install.php` all open the same wizard) and create the first admin.
4. Sign in at `/login.php`. Delete the installer files after setup
   (the app reminds you; see `DEPLOY.md`).

## Upgrade from BookMe V1.14 (or any V1.x)

Replace the files, **keep** `config/db.php`, `uploads/`, and your database.
No new schema file ships with 1.14.0. If you are upgrading from before
V1.11, also run `database/schema_1_11.sql` once (plus `schema_1_9.sql` /
`schema_1_10.sql` / `schema_1_3.sql` if you skipped those releases — see
`docs/history/` for the per-release notes).

**Branding on upgrade:** if your site already has a saved `site_name`,
nothing changes — your business name always wins over the product name.
Only fresh installs (and sites with no saved name) now default to
"SuccezoSuite" instead of "BookMe". Your customers' saved data, bookings,
orders and settings are untouched, and the database tables are unchanged.

## Branding

Succezo identity: logo at `assets/succezo-logo.png` (also the tab icon),
default accent Royal `#1E4FD8` (Deep Navy `#0B2A6B` / Gold `#C9A86A` are the
Succezo palette). A business can still set its own name, colours and logo
in Settings — that always overrides the product defaults.

Deliberately unchanged internal identifiers (renaming them would break
existing installs, so they stay): database tables (`bm11_*`, `bm4_*`,
`bm6_*`, `bm13_*`), PHP classes (`BookMe11`, `BookMe13`, …), asset files
(`css/bookme-*.css`, `js/bookme-*.js`), the `BookMe3D` JS global,
`localStorage` keys (`bookme.*`), and the `BOOKME_*` CI/test environment
variables. They are not user-visible.

## Build assets (developers only)

```sh
npm ci --ignore-scripts   # installs dev tooling only; never shipped
npm run build             # copies web-vitals + Font Awesome, rebuilds css/app.css
```

Dev dependencies and their versions in this release:

| Package | This release | Note |
|---|---|---|
| playwright | 1.64.1 | was 1.56.1 |
| @axe-core/playwright | 4.14.0 | was 4.10.2 |
| @fortawesome/fontawesome-free | 6.7.2 | was 6.4.0; local + CDN pins unified |
| tailwindcss | 3.4.19 | was 3.4.17 — latest 3.x |
| web-vitals | 6.2.3 | was 5.1.0; `onLCP`/`onCLS`/`onINP` verified present |
| chart.js (CDN) | 4.6.1 | was 4.5.0, SRI hash recomputed for 4.6.1 |

Held back on purpose, with reasons: **Tailwind v4** (latest 4.3.3) is not a
drop-in upgrade — it removes the config file and `@tailwind` directives
this build uses, and its safelist replacement would drop dynamically built
utility classes, breaking the shipped stylesheet. That migration needs its
own build + browser verification pass. **Font Awesome 7** (latest 7.3.1)
and **FullCalendar 7** (latest 7.1.3) are new majors whose icon/event APIs
need an audit before adoption; both stay on their latest 6.x/4.x lines
(FA 6.7.2, FullCalendar 6.1.11). CI actions were bumped to
`actions/checkout@v5` / `actions/setup-node@v5` with Node 24; PHP stays
8.5 and `setup-php@v2` (already latest).

`node_modules/` is never shipped in the package.

## Project layout

```text
admin.php, index.php, shop.php, portal.php, pos/   entry points
api/, includes/, views/, templates/, public/       application code
config/                                            config + credentials (keep on upgrade)
database/                                          schema + additive migrations
css/, js/, assets/                                styles, scripts, fonts, logo
scripts/                                           CLI tools (integrity, FKs, WA worker, SEO endpoints)
tests/                                             PHP + browser regression suites (also run by CI)
docs/                                              current reference docs
docs/history/                                      per-release reports from the BookMe lineage
.github/workflows/verify.yml                      CI: PHP + MySQL + browser regression
```

## Documentation

- `CHANGELOG.md` — what changed in every release
- `UPGRADE.md` — platform versions + upgrade paths
- `DEPLOY.md` — deployment and post-install security
- `docs/SETUP.md`, `docs/SETUP_GUIDE.md`, `docs/README_SETUP.md` — setup
- `docs/BILLING.md`, `docs/APPEARANCE.md`, `docs/BRANDING_AND_STOREFRONT.md`,
  `docs/SHOP_README.md` — feature reference
- `docs/SEO_PRODUCTION_V114.md` — the latest SEO + production audit report
- `docs/history/` — the full BookMe V1.1–V1.14 release history

## Cleanup in this release

Removed only files proven to be exact duplicates with no unique referrer:
`config/database.php` (identical to the canonical, documented `config/db.php`)
and `nginx-vps.conf` (identical to `nginx.conf`; the maintained Nginx example
is now `succezosuite-nginx.conf`). Kept on purpose despite looking
duplicated: the three installer aliases (`install.php`, `installer.php`,
`bookme_install.php` — all documented public entry points) and the legacy
`pages/automation.php` / `pages/automations.php` pair (both are reachable
routes). No `.env`, `.bak`, empty, or stray file was found in the package.
Historical release notes were moved to `docs/history/`, not deleted.

## Standing limits (unchanged from V1.14)

Shop checkout is cash-on-delivery only; online checkout, offline POS,
webhook auto-application and auto-marking subscription charges paid are
deliberately not built. GST output is a summary for filing, not a filing.
Live gateway/calendar/sending features need the business's own provider
credentials. Backup restore is not atomic for DDL. Full server-side
translation is not built (JS sidebar layer only). See
`docs/SEO_PRODUCTION_V114.md` for the full list and the CONDITIONALLY READY
verdict: schedule `cron.php`, run a real-MySQL pass, and do a browser pass
on your own machine.
