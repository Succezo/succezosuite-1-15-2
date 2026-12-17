# BookMe V1.2 — Complete Feature List & Gap Analysis

This document is the audit the user asked for: **every feature, the gap
found in it (if any), and what was fixed in V1.2 versus what is still
honestly limited.** Nothing here is claimed from the README alone — each
line was checked against the code in this folder.

## 1. Complete feature inventory

### Admin shell & navigation (31 views)
Dashboard, Business 360, Bookings, POS (launcher → `/pos/index.php`),
Shop, Customers, Inventory, Finance, Billing, Payments, Shipments,
Team, Roles, Chat, WhatsApp, Meetings, Marketing, Growth Hub, Landing
Pages, Industry Templates / Themes, Forms, Media, Integrations (legacy),
Integration Hub (v6), Resources, Tools, Reports, Google, Microsoft 365,
Settings, Experience Studio, **Notifications (new in V1.2)**.
Plus: 3D/motion system, command palette (Ctrl/Cmd+K), dark/light/auto
theme, PWA (manifest + service worker, static assets only), print CSS,
sidebar language switcher (en/hi/es).

### Bookings & appointments
Services, staff & schedules, calendar (FullCalendar), slots with
overlap checking, public booking widget, booking create/update/cancel
(admin + public API), recurring series (v4), group capacity, check-in,
cancellation policy & fee, reschedule/cancel history (v3), waitlist,
smart slots, service add-ons, packages & credits, customer notes,
loyalty points, deposit calculator, meeting join window & timezone,
ICS export, booking reminders (cron).

### Shop / e-commerce & POS
Products, variants, categories, cart, wishlist, checkout, orders,
coupons, product reviews (approve/hide), shipments, POS terminal with
sessions/transactions, barcode scan & labels, held carts, abandoned
carts, gift cards, bundles, split payments, instalments, cash drawer.

### Customers / CRM
Customers (create/update/soft-delete), contacts, deals & activities,
lead score, RFM segmentation, referrals, loyalty, customer notes,
customer export (GDPR-style, V1.2: now includes name-matched reviews).

### Inventory & purchasing
Products, stock levels, low/out-of-stock alerts, FEFO batches, stock
forecast, purchases & purchase orders, suppliers, categories, stock
movements, CSV import, barcode labels.

### Finance & billing
Invoices (items, tax, discount, balance), payments & refunds, payment
gateways (Razorpay, PhonePe, Paytm, UPI QR), instalments, aging &
dunning, tax/GST calculators, currency conversion (admin-supplied
rate), billing stats & reconciliation check, reports (POS sales,
hourly sales, billing status).

### Shipments
Shipment creation, Shiprocket / Delhivery / Blue Dart / India Post
tracking links (v6, no API key) and status mapping, shipment tracking
events, shipment settings.

### Team & HR
Staff, schedules, time off, leave requests, shift overlap, overtime,
roles & permissions (custom roles, hierarchy), team invitations.

### Communication
Chat wizard & inbox, WhatsApp (UltraMsg / Meta / Twilio) with template
queue + worker + cron, meetings (Jitsi-style links, records), SMS
(Twilio, v6), Slack messages (v6), in-app notifications + API, and
**now a Notifications screen (V1.2)**.

### Marketing & landing pages
Landing page builder (22+ blocks), themes, page versions & A/B
variants with winner picking (≥30 views), SEO score, UTM builder,
funnel rates, campaigns, forms & submissions, industry templates
(12 presets that seed services + business hours), chat automation
rules, workflows.

### Integrations
Legacy integrations table (Google, Microsoft, webhooks, payments),
Google Workspace OAuth (calendar, contacts, Drive, Gmail, GMB),
Microsoft 365 OAuth (mail, calendar, contacts, files, Teams, OneDrive,
SharePoint), and the v6 Integration Hub: 12 providers, signed event
dispatcher with delivery log, explicit one-record sync, Slack/SMS
tests, no-OAuth calendar links, OAuth readiness, log-only payment
webhook receiver (Razorpay/Stripe, verified or 401), CRM webhook,
Sheets-ready CSV, analytics snippets (copy-paste, not auto-injected).

### System, auth & operations
Login, password reset (token, expiry), session fingerprint & expiry,
CSRF tokens, rate limits, audit log (written; no admin UI — see
remaining gaps), cron (reminders, auto-complete, log/chat cleanup,
WhatsApp queue), exports (CSV bookings/customers/orders ≤5000 rows,
JSON customer export), business health check, Business 360, setup
checklist, system check (PHP + extensions).

## 2. Gap analysis — method
Checked, not assumed: (a) every admin view for tenant scoping
(`admin_id` filter), (b) every query for columns that do not exist in
`database/schema_current.sql` / `schema_v3.sql` / `schema_v4.sql`,
(c) PDO call patterns (`->execute()->fetchAll()`, `$pdo->fetch()`),
(d) cron step-by-step, (e) authorization for every view, (f) dead UI
(buttons with no handler, API with no screen), (g) exports, (h) language
dictionary coverage, (i) revenue/status arithmetic.

## 3. Gaps FIXED in V1.2

| # | Severity | Gap (evidence) | Fix |
|---|---|---|---|
| G1 | **Critical — privacy** | `views/bookings.php` listed bookings, services and staff with **no `admin_id` filter** — every business saw every business's data. All other admin views were already scoped (checked). | All three lists now `WHERE admin_id=?` with `$user['id']`. |
| G2 | **Critical — broken** | Legacy `sync_calendar` (`api/v2/handlers/integrations.php`): wrong columns (`booking_date`/`start_time`), `->execute()->fetchAll()` fatal (execute returns bool), and every POST counted as synced without checking HTTP. | Correct columns (`date`/`time_slot`/`time`), real statement fetch, HTTP 2xx only counts as synced, returns `partial` + `failed` count, empty webhook URL rejected. |
| G3 | **Critical — broken** | `send_reminder` (`api/v2/api.php`): `$pdo->fetch()` does not exist (fatal), plus the same wrong `booking_date`/`start_time` columns. | Real statement fetch, `date`/`time_slot`, phone fallback (`c_phone` → `customer_phone` → `visitor_phone`), honest 400/503 when no phone or no WhatsApp sender (previously returned success even when nothing was sent). |
| G4 | **Critical — broken** | Cron reminders: step 1 called `send_notification()` / `send_whatsapp_message()` with a signature **no loaded file defines**, so step 1 fatalled with an `Error` — and `catch (Exception)` does not catch `Error`, so steps 2–6 (including the WhatsApp queue) never ran. Step 1's window also almost never matched (tomorrow's date + today's time window). Step 2 labelled "24hr" but used +2 days. | Local `cron_notify()` / `cron_whatsapp()` helpers in `cron.php` (local on purpose — other files define `send_notification()` with different signatures), step 1 = bookings in the next 2 hours (`CONCAT(date,' ',time) BETWEEN NOW() AND NOW()+2h`, midnight-safe), step 2 = tomorrow, all steps now `catch (Throwable)`, reminder messages corrected (today vs tomorrow). |
| G5 | **High — access** | Team was locked to platform `super_admin` only, so a business owner could not manage their own staff — even though `views/team.php` is already scoped to `$user['id']`. | `includes/authorization.php`: Team now `admin` + `super_admin`. |
| G6 | **High — broken** | Admin bookings list API (`api/v2/api.php`): `WHERE deleted_at IS NULL` — the bookings table has **no** `deleted_at` column (it has `cancelled_at`). | Condition removed; ordering by `date, time_slot` kept. |
| G7 | **Medium — wrong numbers** | Dashboard + v4 `next-actions` overdue invoices used `status IN ('unpaid','overdue')` — the billing system uses `payment_status` (`pending`/`partial`/`paid`/`overdue`); `unpaid` is not even a valid value, so overdue counts undercounted. | Both now `payment_status IN ('pending','partial','overdue') AND due_date < CURDATE()`, matching `includes/billing.php`. |
| G8 | **Medium — wrong numbers** | Dashboard revenue summed `total_amount` for invoices with a `paid_at` timestamp — a field only one code path sets. | Revenue is now `SUM(paid_amount)` — money actually collected. |
| G9 | **Medium — missing screen** | Notifications API existed (`api/notifications.php`, scoped, mark-read) but there was **no screen** — cron reminders and booking notifications were write-only. | New `views/notifications.php` (admin-scoped list + mark-all-read, CSRF), wired into nav (System group) and `allowedViews`. All roles may open it per the existing authorization rule. |
| G10 | **Medium — incomplete export** | Customer export excluded v3 service reviews (keyed by name, not email) — a known v5 limit. | Export now resolves email → customer name, then includes that customer's reviews as `reviews_by_name_match`, explicitly labelled as a name match, never as an email match. Bookings export also now falls back `visitor_name` → `customer_name`. |
| G11 | **Low — incomplete translation** | Sidebar dictionary missed POS, Business 360, Integration Hub, Themes, Templates, Google, MS 365, Notifications, and all group headings (left in English). | Dictionary extended (hi + es) and group headings now translate too. Scope remains sidebar-only — see remaining gaps. |
| G12 | **Low — consistency** | Dashboard counted services by the legacy `active` flag while every other view uses `is_active` (both columns exist). | Dashboard now uses `is_active`. |

## 4. Gaps NOT fixed in V1.2 — stated, not hidden

| Gap | Why it is not a one-line fix | What to do instead |
|---|---|---|
| Full-app translation (not just sidebar) | Every view would need server-side string migration; a JS dictionary for the whole app would be false. | Keep sidebar switcher; translate one module at a time, starting with Settings, if wanted. |
| Live payment gateway / live FX rates | Needs the business's own live credentials and a rate feed; test-mode adapters exist. | Configure live keys in Settings → Payments; supply the FX rate in the currency calculator. |
| Google/Microsoft **API** calendar sync | Needs a real OAuth token (V1.1 added the connect links + readiness check). | Connect via Google / Microsoft views, then use the Hub's readiness check. |
| Full database backup / restore UI | Exports are CSV/JSON, not a backup; a web backup UI that dumps a live DB is a security decision, not a button. | `mysqldump` + uploads folder, as documented in Tools. |
| 2FA / MFA | No TOTP/SMS second factor exists in this codebase; adding one touches login, sessions and recovery. | If wanted, this is the next feature build — say so and it will be built as its own tested pass, not bolted on here. |
| Audit-log admin UI | `audit_log` is written by code but has no screen. | Query the table directly, or ask for an Audit view as the next build. |
| No auto-sync / no auto order mutation from webhooks | Deliberate: v6's receiver logs only, and dispatch is explicit, so a bad webhook cannot corrupt orders. | Use the Hub's explicit Sync; do not ask for auto-mutation without an approval/rollback design. |

## 5. How to verify V1.2
1. Log in as two different business admins → Bookings shows only your own bookings (G1).
2. Admin → Team as a business admin (not super_admin) → opens (G5).
3. Admin → Notifications → cron reminders appear; Mark all read works (G9).
4. `GET /cron.php?key=…` (or CLI) → `results` contains all steps, not a fatal at step 1 (G4).
5. Legacy calendar sync + WhatsApp reminder via the v2 API → real counts, not a 500 (G2/G3/G6).
6. Dashboard overdue + revenue now match Finance/Billing (G7/G8).
7. `api/v5.php?action=customer-export&email=…` → includes `reviews_by_name_match` when the customer has reviews (G10).
