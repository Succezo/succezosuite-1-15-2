# BookMe V1.3 — Remaining Gaps Fixed + Features Enhanced

This release closes the "remaining gaps" table from V1.2's
FEATURES_AND_GAPS.md, plus enhancements. Each item states what is
actually live and what still needs your own credentials.

## Fixed in V1.3
- **2FA / MFA — FIXED.** TOTP (RFC 6238, SHA-1, 30s, ±1 step) in
  `includes/bookme-13.php` (RFC test vector verified: secret for
  "12345678901234567890" at 59s → 287082). Admin → Security:
  generate secret (session-held until proven), manual entry
  (no QR image — a QR service would receive your secret), confirm
  with a code, 8 hashed single-use backup codes, disable with
  password + code. Login: password first, then `verify-2fa.php`
  (server-side pending state, 10 minutes). Lost authenticator?
  Backup code, or password reset by email — which disables 2FA
  and audits it (`2fa_disabled_by_password_reset`). Tables:
  `bm13_totp`, `bm13_backup_codes` (`database/schema_1_3.sql`).
  Honest limit: the TOTP secret is stored in the DB (it must be,
  to verify codes) — keep DB access restricted.
- **Audit-log UI — FIXED.** Admin → Audit Log: your business's
  `audit_log` rows only, filter by action, 100/page, CSV export.
  Logins, OAuth, 2FA and webhook approvals are already written
  there by existing code.
- **Full database backup / restore — FIXED.** Admin → Backup:
  download a full SQL dump (`api/backup.php`, admin-only, no
  mysqldump shell call, no password in a command line). Excluded:
  sessions, api_tokens, password_resets, rate_limits. Restore:
  upload ≤20 MB, current password + confirmation checkbox, only
  CREATE TABLE / INSERT / REPLACE statements run (quote-aware
  splitter, tested with semicolons inside strings), others skipped
  and counted. NOT atomic for DDL (MySQL commits DDL implicitly)
  — take a fresh backup first and test on a copy.
- **Live calendar API sync — FIXED.** Integration Hub → Live
  calendar sync, or `api/v13.php` `calendar-sync`: creates a real
  Google Calendar / Microsoft 365 event from a booking, using
  your saved OAuth token (refreshed via `OAuthConnections`).
  Google event id is stored back on the booking. No token, expired
  token, or provider rejection → a real error, never a fake success.
  Still needs: a completed OAuth connection (V1.1 links).
- **Live FX rates — FIXED (with fallback).** `api/v13.php`
  `fx-live&base=USD`: live rates from a public rate API
  (api.exchangerate-api.com, no key). If it is down, it returns
  an error object — use the admin-supplied rate instead, never a
  stale rate presented as live.
- **Live payment gateway check — FIXED (connectivity, not a sale).**
  `api/v13.php` `gateway-check`: calls Razorpay's live API with
  your configured key ID/secret and reports verified/failed.
  Secret is never returned. This proves credentials work; it does
  not move money.
- **Webhook order mutation — FIXED SAFELY (explicit approval).**
  Integration Hub → Verified payment webhooks: an admin may
  apply a `received_verified` event only if it identifies an
  order for this business, the order is not already paid, and
  the amount matches the total (minor units → currency, ±0.01).
  Atomic claim (`status='applied'` on first approval) makes a
  second click a no-op. Applied orders get a `payments` row and
  an audit entry. Amount mismatch, unknown order, or cross-admin
  order → blocked, with the reason shown. Nothing is applied
  automatically — that deliberate V1.2 rule stands.

## Enhanced in V1.3
- **Translation:** sidebar dictionary now also covers common
  admin words (Save/Cancel/Delete/Edit/Search/Filter/Export/
  Total/Status/Name/Date/Amount/Price/Actions, hi + es) applied
  to exact whole-node matches in buttons, headings, table headers
  and labels. Still JS-based and not full server-side translation
  — every view's sentences remain English. A full translation is
  a per-view migration, not a dictionary.
- **Tools:** Backup, Audit, Security and live FX / gateway cards.
- **Notifications:** cron reminders (fixed in V1.2) now land in a
  screen that exists (V1.2) and in an audit trail (V1.3).

## Still needs your own credentials (not code)
- OAuth tokens for calendar sync, Razorpay live keys for the
  gateway check, a rate API (public, no key) for FX. Without
  them, each feature reports "not configured" instead of
  pretending to work.

## Install / upgrade from V1.2
Replace files, keep `config/db.php`, uploads and your database,
run `database/schema_1_3.sql` once. No existing table is altered.
Then: Admin → Security (enable 2FA, save backup codes),
Admin → Backup (download a backup before relying on restore),
Admin → Audit Log (confirm entries appear).
