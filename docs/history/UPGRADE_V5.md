# BookMe v5 — System-Wide Gap Fix (audit first, then fix)

Built on v4, same app, same modules, additive only. No v2/v3/v4 file,
workflow or table was rewritten or removed. v5 adds **no new tables** —
it fixes workflows that were dead ends in the existing schema.

## 1. The audit (evidence, not a wish list)

| # | Gap found | Evidence in v4 | Status in v5 |
|---|---|---|---|
| 1 | Finance page blank | `views/finance.php` = 16 lines, layout only, no content | **Fixed** — real invoice/payment totals, by-method, recent payments |
| 2 | Marketing page blank | `views/marketing.php` = 16 lines, layout only | **Fixed** — coupon/page/referral/review/order counts + UTM builder |
| 3 | Resources page blank | `views/resources.php` = 16 lines, layout only | **Fixed** — staff/service/product counts + staff list |
| 4 | Tools page blank | `views/tools.php` = 16 lines, layout only | **Fixed** — toolbox: health, exports, WhatsApp queue, hubs, print |
| 5 | Team page blank | `views/team.php` = 11 lines, layout only | **Fixed** — staff list with booking counts + v4 leave requests |
| 6 | Payments page fake | `views/payments.php` hardcoded `$0` / “No transactions” | **Fixed** — real `payments` table totals, by-method, recent list |
| 7 | Review approval data-level only | v3/v4 honest limit; no button anywhere | **Fixed** — `review-moderate` state machine + Approve/Hide buttons in Experience Studio |
| 8 | A/B never picked a winner | v4 stored `views`/`conversions`, no winner logic | **Fixed** — conversion-rate winner, ≥30 views guard, in Growth Hub |
| 9 | WhatsApp queue write-only | v4 `bm4_wa_queue` had no sender/worker | **Fixed** — `scripts/wa-queue-worker.php` + `cron.php` step, reusing the existing WhatsApp provider class (UltraMsg/Meta/Twilio) |
| 10 | Shop “Write a review” dead | `views/storefront.php`: `alert('Review feature coming soon')` | **Fixed** — wired to the existing shop `add_review` endpoint (which already existed and was unused by this button) |
| 11 | Industry template did nothing real | `views/industry_templates.php` only set `settings.industry` | **Fixed** — seeds starter services (idempotent by name), sets business hours, shows the services on the card |
| 12 | No portable export / health check | No export endpoint, no health endpoint | **Fixed** — `api/v5.php` CSV export (bookings/customers/orders, ≤5000 rows), customer export (JSON), business health check |
| 13 | Currency only USD/INR/EUR/GBP | `format_currency` in `includes/functions.php` | **Fixed** — AED/AUD/CAD/SGD/JPY/CNY/CHF/NZD added; `api/v5.php` tax, GST split, currency-convert calculators |
| 14 | No language support at all | `<html lang="en">` everywhere, no switcher | **Partial** — sidebar nav switcher (en/hi/es) in `js/bookme-v5.js`. It translates sidebar labels only; it does NOT claim to translate the whole app (see §3) |
| 15 | Keyboard focus invisible on 3D buttons | v3/v4 3D styles, no `:focus-visible` | **Fixed** — `css/bookme-v5.css` focus ring + print styles (sidebar/topbar hidden when printing invoices) |

## 2. What v5 adds, file by file

- `includes/bookme-v5.php` — `BookMeV5`: review state machine, A/B winner,
  12 business presets, tax/GST/currency math, WhatsApp queue worker,
  business health, CSV export helpers. All DB calls degrade to empty
  results when a table is missing, like v3/v4.
- `api/v5.php` — public calculators (tax, GST split, currency convert);
  admin: health, WhatsApp queue, variants, variant winner, preset apply,
  WhatsApp process, CSV export download, customer export (JSON).
  Exports are admin-only and capped at 5000 rows.
- `api/enhancements.php` — new admin action `review-moderate`.
- `views/finance.php`, `marketing.php`, `resources.php`, `tools.php`,
  `team.php`, `payments.php` — rewritten from blank/hardcoded to real data
  (all queries in try/catch, so a missing table shows “none yet”, not a 500).
- `views/industry_templates.php` — preset seeding + service preview.
- `views/experience.php` — Approve / Hide buttons on pending reviews.
- `views/growth.php` — A/B winner panel + WhatsApp queue panel.
- `views/storefront.php` — real shop-review form.
- `views/dashboard.php` — Business Health card (link to Tools + health JSON).
- `scripts/wa-queue-worker.php` — CLI worker, `php scripts/wa-queue-worker.php [admin_id]`.
- `cron.php` — new step 6 runs the WhatsApp queue; unconfigured admins are
  reported as `not_configured`, never failed.
- `css/bookme-v5.css` + `js/bookme-v5.js` — wired in `templates/layout.php` /
  `layout_end.php`; focus-visible, print, reduced-motion, sidebar language.
- `includes/functions.php` — only the currency symbol map was extended.
  Nothing else in v2 was touched.

## 3. Honest limits — what v5 does NOT do

- **Not a full translation.** The language switcher covers sidebar labels
  only. Every other view remains English until it is migrated to
  server-side translation. Anyone claiming otherwise from a JS dictionary
  would be wrong.
- **Not a full backup.** CSV/JSON exports are portable data, not a database
  backup. For a full backup, still use mysqldump + your uploads folder.
- **WhatsApp still needs your provider credentials.** The worker sends
  through UltraMsg / Meta / Twilio only when configured in Settings; with
  no provider it deliberately sends nothing and reports `not_configured`.
  No new WhatsApp vendor was invented.
- **No live payment gateway was added.** Payments still use the existing
  Razorpay/UPI configuration in Settings; v5 only makes the existing
  payment data visible instead of hardcoded $0.
- **No live exchange rates.** Currency conversion uses a rate you supply
  (`api/v5.php?action=currency-convert&rate=…`) — it never pretends to
  fetch a live rate it cannot verify.
- **Customer export excludes service reviews.** v3 service reviews are
  keyed by customer *name*, not email, so exporting them by email would
  be guesswork. Bookings, orders and waitlist (all email-keyed) are included.
- **Team page is super-admin only.** That is v2's authorization rule
  (`includes/authorization.php`: team → `super_admin` only, even before
  the admin check). v5 fills the page with real data; it does not change
  that access rule.
- **A/B winner needs 30 views.** Below that, `variant-winner` returns a
  clear error instead of picking a 1/1 fluke.
- **No new tables.** If you already ran `schema_v3.sql` / `schema_v4.sql`,
  there is nothing new to run for v5.

## 4. Install

1. Replace files, keep your `config/db.php` and uploads.
2. If you have not already, run `database/schema_v3.sql` then
   `database/schema_v4.sql` once.
3. (Optional) Add to cron, e.g. every 5 minutes, in addition to `cron.php`:
   `php scripts/wa-queue-worker.php`
4. Open Admin → Tools for health + exports, Admin → Growth Hub for the
   A/B winner and WhatsApp queue, Admin → Experience Studio to approve
   reviews, Admin → Industry Templates to apply a business preset.

## 5. For every kind of business

The 12 presets (retail, restaurant, pharmacy, grocery, salon/spa,
electronics, fashion, cafe, education, hospital/clinic, real estate,
service center) now seed real starter services instead of setting one
setting. A business type not in the list still works the same way:
services, bookings, shop, POS, invoices and staff are all generic, and
the presets are additive — applying one never deletes your existing
services, staff or products.
