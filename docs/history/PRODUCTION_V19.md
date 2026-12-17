# BookMe V1.9 — Production-grade audit, fix, hardening & validation

Scope note: this pass audited the whole app as a production team would,
but it did NOT rewrite it, and it did NOT claim coverage it cannot prove
in this environment (no MySQL here, no browser run on the owner's machine).
Every fix below was confirmed in code before it was made; every area
marked PASS has a named piece of evidence. Areas that could not be
executed here are marked PARTIAL with the reason, not PASS.

## A. Executive summary

Status: **CONDITIONALLY READY** — all confirmed P0/P1 defects found in
this pass are fixed and regression-tested. Remaining risks are the
standing ones (no FK constraints, no live MySQL/browser run here, and
the owner's own credentials still required for live integrations), plus
the P3 items listed at the end. It is NOT declared unconditionally READY
because a production launch still needs a run against real MySQL and a
browser pass on the owner's machine.

## B. Files changed (and why)

- `api/shop.php` — order status/payment_status whitelist, 404 on missing
  order for update and delete, 400 on empty update.
- `views/shop.php` — UI status list now matches the schema ENUM
  (`confirmed` out, `refunded` in).
- `api/v2/api.php` — themes apply: generic 500 + dedupe services.
- `cron.php` — idempotent reminders (dedupe + WhatsApp only on new).
- `includes/bookme-v5.php` — atomic WA queue claim + stale reclaim.
- `database/schema_1_9.sql` (new) + `database/schema_v4.sql` — `sending`
  ENUM value + `claimed_at` column for the queue claim.
- `config/config.php`, `VERSION`, `CHANGELOG.md`, this doc.

## C. Bugs fixed (issue / root cause / fix / test)

1. **P1 — Order status could be set to any string, and the UI offered an
   impossible value.** Root cause: `update_order` passed input straight
   to SQL, and the UI list was written from product intuition, not the
   schema. The orders ENUM has no `confirmed`. Fix: whitelist both
   status fields to the schema ENUMs; UI corrected. Test: test_19
   whitelist cases + shipped-SQL presence checks.
2. **P1 — Fake success on missing orders.** Root cause: `rowCount()` was
   never checked on update/delete. Fix: 404 when nothing was affected.
   Test: test_19 (two presence checks).
3. **P2 — Themes apply duplicated services and leaked errors.** Root
   cause: the v2 API copy of theme application never got the V1.7
   dedupe fix, and its catch returned the raw exception text. Fix:
   dedupe + log internally + generic 500. Test: test_19.
4. **P1 — Cron reminders spammed on every run.** Root cause:
   `cron_notify()` unconditionally inserted and the caller unconditionally
   sent WhatsApp; nothing recorded that a reminder had already gone out.
   Fix: dedupe on (admin, kind, deterministic message), return bool, send
   only on new. Test: test_19 simulation (first/second/different).
5. **P1 — WhatsApp queue double-send race.** Root cause: workers selected
   `status='queued'` rows with no claim, so two runs could send the same
   message. Fix: atomic queued->sending claim, stale reclaim after 30
   minutes, unconfigured rows back to queued. Caught during this pass:
   the first version of the fix used a `sending` status that the ENUM did
   not contain — fixed by the additive migration instead of assuming the
   ENUM. Test: test_19 claim simulation (first claims, second skipped).

## D. Architecture changes

None structural. The claim adds one ENUM value and one nullable column;
everything else is validation, dedupe, and error-message discipline
inside existing handlers. No endpoint, table, or business rule was
removed or renamed.

## E. Security findings

- No hardcoded production secrets (sweep clean; only `.env.example`).
- No SQL injection found in audited paths (prepared statements
  throughout); no raw user input in `ORDER BY`/table names in the paths
  checked (shop list uses a whitelisted sort map in storefront-data).
- XSS: public output uses `e()`/`htmlspecialchars()` in the audited
  templates; SVG uploads are sanitized to an allow-list.
- CSRF: `guard_api()` verifies tokens on mutating methods; public
  booking/contact endpoints use `guard_public_booking()` + rate limits.
- IDOR: previously fixed areas (reviews, tickets, shipments, team,
  resources, shop) re-verified scoped; this pass found no new IDOR.
- Wildcard CORS: assessed, intentionally kept (see changelog).

## F. Test results (actual counts)

- New `~/workspace/tests/test_19.php`: **20/20**
- V1.8 suite: **16/16**; V1.7 suite: **17/17**; V1.6 suite: **10/10**
- Full PHP lint: clean on every `.php` file
- Build/type checks: N/A — PHP app, no build step and no static
  type-checker in the repo; lint + the suites above are the gate.
- E2E browser tests: NOT RUN here (browser cannot reach this VM and no
  MySQL is available here; the VM's PHP also lacks mbstring and
  `Pdo\Mysql` needs PHP 8.4, so DB-backed tests fail identically on
  V1.8). This is an environment limit, not a regression.

## G. Production readiness

**CONDITIONALLY READY** — deployable after: (1) run
`database/schema_1_9.sql` once on an existing database, (2) run the
suites against real MySQL, (3) a browser pass on the owner's machine,
(4) configure the business's own provider credentials for any live
integration it actually uses. Do not declare it unconditionally ready
until those four are done.

## H. Remaining issues (intentionally left)

- P3: schema has no foreign keys (application-enforced integrity only).
- P3: non-order delete endpoints return success for missing rows
  (idempotent-delete pattern; only order endpoints tightened).
- P3: booking status updates allow cancelled -> confirmed (treated as an
  explicit un-cancel correction, not a state-machine violation).
- P3: failed WA queue rows are terminal (no retry ladder); queued rows
  for unconfigured providers retry each cron run by design.
- Standing limits from V1.7/V1.8: shop COD-only, JS-only translation,
  backup restore not atomic for DDL, webhook application manual by
  design, live calendar/Razorpay/FX need the business's own credentials.
