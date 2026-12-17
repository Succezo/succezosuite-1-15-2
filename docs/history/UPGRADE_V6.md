# BookMe v6 — High-End Integration Layer, Without Damaging Anything

## The user's rule for this release
**No existing code base or functionality was to be damaged.** Every feature
below is enrichment on top of v2–v5, not a rewrite.

## Proof of non-damage (run it yourself)
```
diff -qr bookme-v5 bookme-v6
```
Result:
- **Only 2 existing code files changed**, and only by wiring lines (plus `CHANGELOG.md`, which is documentation):
  - `admin.php` — one entry added to `$allowedViews`: `'integrations_plus'`
  - `templates/layout.php` — one nav item (“Integration Hub”) + one CSS link
- **5 new files, 0 existing logic files edited:**
  `includes/bookme-v6.php`, `api/v6.php`, `views/integrations_plus.php`,
  `database/schema_v6.sql`, `css/bookme-v6.css`
- No v2/v3/v4/v5 function was changed, no table was altered, no booking /
  order / payment flow was hooked into. v6 sends nothing automatically.

## Audit first: what the old integrations actually did (evidence)
| Finding | Evidence | v6 response |
|---|---|---|
| "Connected" without verification | `views/integrations.php` `saveInt()` sets status to Connected unconditionally, without checking the fetch result | v6 statuses: not_configured / configured_unverified / verified / failed. Verified only after a real test succeeds |
| "Encrypted" claim, plain storage | Modal text says credentials are encrypted; `api/v2/handlers/integrations.php` stores `api_key` in a plain column, no encryption step | v6 never claims encryption. Secrets are masked on every read, and the docs state plainly that at-rest encryption is a deployment property, not a v6 feature |
| Calendar "sync" counted failures as synced | `sync_calendar` in the same handler posts to `webhook_url`, ignores the HTTP result, and increments `synced` anyway | v6 dispatcher logs the real HTTP status per attempt; failed = failed |
| Calendar sync used wrong columns | That handler queries `booking_date` / `start_time`; the bookings table uses `date` / `time_slot` | v6 does not reuse that path at all |
| Calendar API needs a token the old flow never gets | `GoogleWorkspace` / `Microsoft365` classes are real, but need an OAuth access token; the old connect flow only saves an api_key | v6 readiness check tells you exactly what is missing, and calendar links work without OAuth today |
| Payment webhooks were already real | Razorpay HMAC, PhonePe and Paytm verification exist in `includes/payments/` | v6 re-implements Razorpay + Stripe verification as pure, testable functions and adds a log-only receiver — it does not replace the existing payment webhooks |

## What v6 adds (Admin → Integration Hub)
- **12 providers**: Custom Webhook / Zapier / Make, Slack, Twilio SMS,
  Google Calendar, Outlook Calendar, Razorpay verification, Stripe
  verification, Shiprocket tracking, Delhivery tracking, CRM sync
  (HubSpot-style webhook), Sheets-ready CSV, Analytics snippets.
- **Universal event dispatcher**: signed JSON (HMAC-SHA256) for booking /
  order / customer events, delivery log with real HTTP results, non-https
  webhook URLs refused, retry status visible in the log.
- **Explicit sync only**: pick one booking or order and press Sync. Nothing
  runs on booking creation, checkout or payment — by design, so existing
  flows cannot break.
- **Slack + Twilio SMS**: test messages only on an explicit click, with
  injected-HTTP tests proving the code path without sending real messages.
- **Calendar links that work today**: Google Calendar template URL +
  Outlook web compose URL from any booking, no OAuth required. API event
  creation is gated behind the readiness check (token present?).
- **Payment webhook receiver**: `/api/v6.php?action=webhook-receive&provider=razorpay|stripe`
  — verifies per-admin v6 secrets (Razorpay falls back to the global
  Settings secret), logs the event, and **changes no order or payment
  status**. Fail closed: unverified = 401.
- **Shipment tracking**: public tracking links for Shiprocket, Delhivery,
  Blue Dart and India Post without any API key, plus a unified status
  mapper (delivered / in_transit / picked_up / returned / cancelled /
  exception / unknown).
- **CRM sync payload**: flat contact + deal shape alongside the full
  entity, sent via the webhook dispatcher. This is a generic webhook, not
  a certified HubSpot or Salesforce app — the Hub says so.
- **Analytics snippets**: Clarity / GA / Meta Pixel snippets are
  *generated for you to paste*, never auto-injected into v2 pages.

## Honest limits
- v6 secrets are stored as supplied in `bm6_integrations.config_json` and
  masked on read. If your database is not encrypted at rest, treat them
  as sensitive. Do not believe any screen that says otherwise.
- Google/Microsoft **API** calendar sync still needs a real OAuth token;
  only the calendar *links* work without one.
- The webhook receiver logs verified payment events only; it does not
  mark orders paid. That is intentional — automatic order mutation from
  a webhook is exactly how existing functionality gets damaged.
- Twilio SMS is separate from Twilio WhatsApp (v2). Configuring one does
  not configure the other.
- Sheets export is a Sheets-ready CSV (v5 format), not a Sheets API write.

## Install
1. Replace files, keep `config/db.php` and uploads. Nothing old is overwritten
   except the two wiring lines above.
2. Run `database/schema_v6.sql` once (3 new tables: `bm6_integrations`,
   `bm6_deliveries`, `bm6_rules`). No existing table is altered.
3. Open Admin → Integration Hub. Configure, Test, then Sync one record.
