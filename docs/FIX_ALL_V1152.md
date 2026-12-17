# SuccezoSuite 1.15.2 — Fix and check all the gaps

A fresh audit of 1.15.1, fixed where a fix exists in this codebase.
The audit found one genuine fake-success bug, one dead-end chat link,
one missing feature (session list), and a long tail of unlabelled
controls. Everything else on the old gap list was re-checked and found
already closed, or is a separate build — see §H.

## What was fixed

### 1. Legacy Integrations connect never worked — but always said "Connected"
`views/integrations.php` `saveInt()` posted to a v2 endpoint that has
no integrations handler and then set the card to "Connected" regardless
of the response, while its modal claimed credentials "are encrypted and
stored securely". Both are gone: the Configure button now opens the
Integration Hub (the real, verified v6 flow), and this view only
displays statuses fetched from `api/v6.php?action=integrations`
(secrets masked by the API), mapped where legacy ids match v6 providers
(slack, stripe, razorpay, webhook, twilio→twilio_sms,
google→google_calendar, microsoft→outlook_calendar). Providers with no
v6 equivalent stay honestly Disconnected.

### 2. Session list + individual revoke (the last P3 from the 1.14.2 audit)
New `includes/bookme-16.php` (`bm16_sessions` / `bm16_revoked_sessions`,
auto-created): every browser session registers a SHA-256 hash of its
session id — never the id itself — with user agent, IP and last-seen
time. `current_user()` registers on first sight, so logins from before
this release are adopted automatically, and refuses a revoked session
before any page content is produced. The Security view now lists all
sessions (this browser marked), lets you revoke one, or sign out all
others; logout deletes the row. Revoke is tenant-scoped (a business
cannot revoke another's session) and bookkeeping failures can never
break authentication. Note: the earlier "no session list possible"
framing was wrong — sessions are PHP files, but a registration table
solves enumeration without scanning session files. The global
sign-out-everywhere from 1.15.1 (version bump) still exists alongside
this; use revoke for one device, revoke-all for everything.

### 3. Accessibility: 58 more controls labelled
Every remaining placeholder-only control in admin views, both POS
variants, the public contact/booking forms and the chat input now
carries an `aria-label` derived from its placeholder (17 files). One
caution from the build: `public/render.php` renders its forms inside
double-quoted PHP strings, so labels there use single-quoted
attributes — the first pass broke the file's PHP syntax and the
harness caught it before shipping (fixed, lint clean).

### 4. Chat booking no longer dead-ends
The landing-page booking section only renders when the page has a
booking block, but chat's "Book Now" always anchored to `#booking`.
It now anchors when the block exists and otherwise links to the
standalone booking page. (The form itself already renders the service's
intake questions since 1.15.0, so chat bookings can answer them.)

### 5. Rate limits extended
Authenticated POST to `api/v2/api.php` and PATCH to `api/bookings.php`
are now limited to 120/min per business, matching v11/v15. Public
booking/contact/chat limits are unchanged.

## Re-checked and already closed (not re-claimed)
Cron/DB timezone (1.15.1), v11/v15 limits (1.15.1), toasts + scroll
restore (1.15.1), meetings real copy (1.15.1), Operations + portal
labels (1.14), subscription billing in cron (1.14), chat session page
binding (1.14.2), Operations audit trail (1.14.2). The second POS at
`public/pos/index.php` was checked: it is auth-gated and tenant-scoped
via `resource_owner_id` like the main POS — a duplicate UI, not a leak;
it is left in place (bookmarks may point at it) and the canonical POS
remains `/pos/index.php`.

## Tests
- **New test_31 16/16** (version, labels, legacy-integrations fix,
  chat fallback, extended limits, live session register/list/revoke/
  revoke-others/cross-business-refusal, auth hooks, 1.15.0/1.15.1
  regressions). Two harness bugs during the run, both in the test:
  a dropped quote in one needle and a label-quoting mismatch after
  the render.php fix.
- **Lineage test_16..test_30 all green, PHP lint 277/277**
  (276 + new bookme-16.php), node --check 14/14, zip matches folder.

## H. What remains, and why it is not in this release
- **Offline POS, shop online checkout, full server-side translation,
  SAML, per-branch storefront identity, GST filing:** separate builds,
  not fixes. Online checkout in particular still needs a gateway
  redirect + verified webhook + a live-key test; a partial version
  would risk recording money incorrectly, and the legacy integrations
  bug fixed above is exactly what that kind of shortcut produces.
- **Backup restore DDL atomicity:** MySQL DDL auto-commits; no code
  change in this stack makes it atomic. Validate-first + safety
  backup (V1.10) remains the mitigation.
- **Verification only your machine / CI can give:** CI run on push,
  real-MySQL run, browser pass, live gateway charge, real-device
  rendering. Session revoke, the integrations fix and the new labels
  are therefore statically + SQLite-logic verified here, not
  live-tested — stated, not hidden.
