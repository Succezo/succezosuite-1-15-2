# SuccezoSuite 1.15.1 — Fix and implement all (fixable remainder)

Follow-up to 1.15.0, built from its own "honestly not done" list plus the
P3 items from the 1.14.2 audit. Everything below that could be fixed in
this codebase was fixed; the items that cannot be fixed here are listed
in §H with the exact reason, not hidden.

## What was fixed and implemented

### 1. Toasts everywhere — no more blocking alerts as primary UI
Every remaining `alert()` in the admin and POS surfaces now shows a toast
instead (with `alert()` kept only as a fallback if the shared script fails
to load): shop product/category/coupon/shipping forms, order lookup,
shop settings save, labels selection, landing-builder JSON errors, review
moderation, webhook-apply, and the POS barcode "not found" message.
Operations views already used toasts in 1.15.0.

### 2. Operations success no longer feels like a reset
Operations actions still reload (their lists are server-rendered, so a
reload is how fresh data appears), but success now shows a confirmation
toast that survives the reload and restores the previous scroll position
(`bmReloadWithToast()` in `js/bookme-forms.js`, used by accounting,
branches, pipeline, subscriptions, payroll and booking questions, plus
webhook-apply). The reload itself is unchanged behaviour; the lost
context around it is fixed.

### 3. Meetings share actually copies the link
`shareMeeting()` previously showed "Meeting link copied!" without copying
anything. It now receives the meeting's real URL, copies it via the
Clipboard API (with a select-and-copy fallback), and toasts success or a
real failure. With no URL it says so instead of claiming a copy.

### 4. Authenticated write APIs are rate-limited
`api/v11.php` and `api/v15.php` POST actions are now limited to 120
requests per minute per business (429 with `Retry-After` on excess, via
the existing `check_rate_limit()`). Public booking already had 30/60,
password reset 3/hour, login lockout — those are unchanged.

### 5. Database clock aligned with the app clock
`Database::getConnection()` now runs `SET time_zone = '<offset>'`
derived from `APP_TIMEZONE` (offset form, so it works without the MySQL
timezone tables; failures are swallowed so a connection can never break
over this). Cron reminders, overdue checks and reporting that use
`NOW()`/`CURDATE()` now follow the app timezone instead of the DB
server's timezone.

### 6. Sign out everywhere (without changing your password)
New Security view action: confirm with your current password and every
other session for the account is ended. Implementation uses the existing
settings table — a `session_version` counter, checked in
`current_user()` on every request, stamped at login, bumped on revoke
(the current browser keeps the new version and stays signed in; the
revoke is audited as `sessions_revoked`). Sessions created before this
release carry no version and count as version 0, so existing logins
survive until the first revoke. Note, corrected from the earlier gap
list: changing your password already ended other sessions, because
every session is tied to the current password hash
(`auth_fingerprint`); what was missing was revoking without a password
change, and that is what this adds. There is still no session *list*
UI — sessions are PHP file sessions, not database rows, so listing
them would require session tracking infrastructure; that is a separate
build, not a one-line fix.

### 7. Accessibility: POS and meetings modal labelled
POS search and payment-method controls and the meetings modal inputs
now carry `aria-label`s; the hidden barcode input is `aria-hidden`.
Public booking forms already had visible `<label>`s, and Operations +
portal were already at 51/51 — those were verified, not re-claimed.

## Files changed vs 1.15.0
`js/bookme-forms.js`, `config/config.php` (DB timezone + version),
`api/v11.php`, `api/v15.php`, `includes/functions.php`,
`includes/authentication.php`, `views/security.php`,
`views/{shop,meetings,labels,landing_builder,experience,integrations_plus,accounting,branches,pipeline,subscriptions,payroll,booking_fields}.php`,
`pos/index.php`, `VERSION`, `CHANGELOG.md`, this doc.

## Tests
- **New test_30** — version, zero bare alerts, real clipboard copy,
  `bmReloadWithToast` + pending toast + scroll restore, ops usage,
  POS/meetings labels, DB timezone setting + offset format, v11/v15
  rate limits, session-version wiring, and core logic regressions.
- **Lineage suites test_16..test_29 all green** (10+17+16+20+30+33+
  17+23+34+35+13+43+26+30), **PHP lint 276/276**, **node --check 14/14**.
  Two harness issues during the run, both in the test (not the app): a
  `${...}` interpolation parse error in one test_30 needle and the VM's
  missing mbstring (same polyfill as test_29) — both fixed in the harness.

## H. What was NOT implemented, and why (honest remainder)

- **Offline POS, shop online checkout, full server-side translation,
  SAML, per-branch storefront identity / custom domains, GST filing:**
  each is a separate build, not a fix. Online checkout in particular
  must not be half-built: it needs a gateway redirect + webhook
  verification + a live-key test, and a partial version would risk
  recording money incorrectly. None of these is claimed done.
- **Chat wizard inline questions:** the wizard is an operator reply UI;
  the visitor chat's "Book Now" opens the full booking form, which now
  renders the service's questions, and `BookingService` validation still
  blocks any booking missing a required answer. Rebuilding the chat
  into a second booking flow would duplicate that form and risk
  breaking it; left as a deliberate future build.
- **Backup restore atomicity for DDL:** MySQL DDL auto-commits, so a
  fully atomic restore is not achievable in this stack; validate-first
  + safety backup (V1.10) remains the mitigation.
- **Verification that only your machine / CI can give:** CI run on push
  (MySQL 9.7.4 + PHP 8.5 + Node 26 + browser suites), real-MySQL run,
  browser pass on your machine, live gateway charge, real-device
  rendering. Session revoke and DB timezone are therefore statically
  verified + logic-checked here, not live-tested — stated, not hidden.
