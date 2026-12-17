# BookMe v4 — Deeper Depth for Every Module + Modern Features

**Built on v3, not instead of it.** v3's 3D system, Experience Studio and
v3 tables/APIs are all still here. v4 adds the next layer. No v2/v3 file
was rewritten, no v2/v3 API changed.

## Install (from v3, or straight from v2)

1. Replace files with this folder (keep `config/db.php` and `.env`).
2. Run the new tables once — or skip it, they auto-create on first use:
   ```bash
   mysql bookme < database/schema_v4.sql
   ```
3. Open **Admin → Growth Hub** (`/admin.php?view=growth`).
4. No composer/npm rebuild. The PWA icons are included
   (`assets/img/bookme-icon-192.png`, `bookme-icon-512.png`).

## What was audited first — and deliberately NOT duplicated

v2 already has, in depth: coupons (create/validate/use, with caps),
purchases, inventory movements, a dark theme (`html[data-theme]` +
appearance switch in the topbar), and WhatsApp API plumbing. Claiming
those as "new in v4" would be wrong, so v4 does not recreate them — it
extends around them (e.g. gift cards sit beside coupons, FEFO batches sit
beside movements, the Growth Hub reuses the existing dark switch).

## Depth, module by module

- **Bookings** — recurring series (daily/weekly/monthly, 1–52), group
  capacity (seats remaining = max − booked), cancellation policy (free
  window in hours + fee %), check-in codes (6 chars, no 0/O/1/I, repeat
  check-in returns the same code), `.ics` export per booking
  (`api/v4.php?action=ics&booking_id=…`, admin session).
- **Landing pages** — SEO score 0–100 with fixable issues (title 30–60,
  description 120–160, heading, image, CTA), A/B variants (weighted pick,
  deterministic per visitor so one visitor never flickers between
  variants), version snapshots before risky edits.
- **Chat** — keyword routing to billing / bookings / sales / support
  (transparent rules, not a fake "AI"), CSAT ratings (1–5, public POST
  with CSRF + rate limit).
- **WhatsApp** — template validation (placeholders must be {{1}},
  {{2}}… in order, ≤1024 chars) and a send queue with status/attempts,
  so a failed send is visible instead of silently lost.
- **Meetings** — join window (15 min before → 15 min after end) and
  timezone conversion, so links can't be opened days early or late.
- **Shop & POS** — gift cards with real balances, expiry and shortfall
  reporting; bundle pricing; variant price deltas; split payments that
  must sum to the total exactly (to the cent); loyalty redemption
  (100 points = 1 currency unit by default); held carts; cash-drawer
  table (open/close, expected vs actual, variance).
- **CRM & Finance** — RFM segments (Champion / Loyal / Regular / New /
  At risk / Lost, thresholds documented in code), lead scores 0–100,
  instalment plans that sum exactly (rounding to the last instalment),
  overdue aging buckets, dunning stages (0 current, 1 gentle, 2 firm,
  3 final), referral codes, abandoned-cart records.
- **Team & HR** — leave requests with inclusive day counts, shift
  overlap detection (end == start is not an overlap), daily (>8h) and
  weekly (>40h) overtime.
- **Marketing** — UTM builder, funnel rates (visit → lead → booking →
  completed, each as % of the previous step).
- **Forms** — conditional field visibility (equals / not_equals /
  contains, all conditions must match) and a spam score (honeypot,
  sub-3-second submission, link count).
- **Inventory** — expiry batches with FEFO picking (earliest-expiring
  first, no expiry = last) and days-of-stock-left at current usage
  (null when usage is 0, not a fake zero).
- **Integrations** — HMAC-SHA256 webhook signing, a retry backoff
  ladder (60s, 300s, 1800s, then stop), and a delivery log table.
- **Reports** — moving averages, growth % (null when there is no
  previous period, not a division-by-zero), CSV row escaping.
- **Smart actions, honestly** — "Next best actions" on the dashboard
  and Growth Hub are rules over real counts (pending bookings,
  waitlist, low stock, pending reviews, overdue invoices). Each action
  states its reason and links to the module. Nothing here pretends to
  be machine learning.

## Modern features

- **Installable PWA** — `manifest.webmanifest` + `sw.js`. The service
  worker caches **static assets only** (v3/v4 CSS/JS, icons). Pages,
  bookings, carts and every API response are network-only, so a booking
  or payment can never be served stale. Registration is skipped on
  plain HTTP (except localhost) and failures are silent.
- **3D extras** — flip cards (`[data-flip]`) and animated progress
  rings (`[data-ring]`) in `css/bookme-v4.css` + `js/bookme-v4.js`,
  under the same motion-off / reduced-motion rules as v3.
- **In-app notifications + audit** — `bm4_notifications` and
  `bm4_audit` (before/after JSON). Audit writes never break the action
  they record.
- **Dark theme** — already in v2 (topbar appearance switch). v4 does
  not fork it; the Growth Hub and dashboard inherit it.

## New API — `api/v4.php` (JSON)

Pure calculators are public GET (no data written): `recurring-dates`,
`cancellation-fee`, `seo-score`, `chat-route`, `wa-validate`,
`join-window`, `convert-time`, `rfm`, `lead-score`, `instalments`,
`aging`, `funnel`, `field-visible`, `spam-score`, `stock-days`,
`bundle-price`, `variant-price`, `loyalty-value`, `utm`,
`moving-average`, `growth`.

Admin GET: `next-actions`, `notifications`, `gift-card?code=`,
`ics&booking_id=` (downloads a file, not JSON).

Admin POST (CSRF): `series`, `checkin`, `page-version`, `wa-queue`,
`gift-card`, `gift-redeem`, `held-cart`, `referral`, `notify`, `leave`,
`stock-batch`, `installment-plan`, `webhook-sign` (secret + payload in
the POST body — never in a URL, so it is not written to access logs).

Public POST (CSRF + rate limit): `chat-rating` only.

## New / changed files

- **New:** `includes/bookme-v4.php`, `api/v4.php`,
  `database/schema_v4.sql` (17 tables), `views/growth.php`,
  `css/bookme-v4.css`, `js/bookme-v4.js`, `manifest.webmanifest`,
  `sw.js`, `assets/img/bookme-icon-*.png`, this file.
- **Changed (surgical):** `templates/layout.php` (v4 CSS + manifest +
  Growth Hub nav), `templates/layout_end.php` (v4 JS), `admin.php`
  (allow `growth`), `includes/authorization.php` (manager / marketer /
  viewer may open the Hub), `views/dashboard.php` (Next best actions),
  `index.php` (manifest + v4 CSS/JS on both homepage branches).
- **Unchanged:** everything else, including all v3 files.

## Honest limits

- v4 does **not** add a live payment gateway, a real WhatsApp send
  (the queue records and validates; sending still uses your existing
  WhatsApp integration), real calendar sync (ICS export instead), or
  email/SMS delivery. Those need your vendor credentials, not more code.
- The service worker will not make the app work offline for bookings —
  that would be unsafe. Offline support is static assets only, by design.
- A/B variant traffic (views/conversions) is stored, but there is no
  automatic winner-picking yet — pick the winner from the stored counts.
- Review approval from v3 is still data-level (`status='approved'`);
  the Growth Hub surfaces pending reviews but does not yet add an
  approve button — say the word and that is the next small build.
