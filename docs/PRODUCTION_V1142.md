# SuccezoSuite 1.14.2 — Production-grade audit, fix, hardening & validation

Full production audit over SuccezoSuite 1.14.1 (the same brief previously run
as V1.9). Method: audit first, fix only what is confirmed broken, re-verify
everything else instead of re-claiming it. No working architecture was
rewritten, no functionality was removed to make tests pass, and no business
rule was changed.

## A. Executive summary

**Verdict: CONDITIONALLY READY** — all P0 and P1 issues found are fixed and
tested; the remaining conditions are the standing ones (CI run on push for
MySQL 9.7 + PHP 8.5 + Node 26 + browser suites, real-MySQL run, browser pass
on your machine, own provider credentials). Nothing in this release changes
the database schema or the upgrade path from 1.14.1 (drop-in file replace).

The codebase was already strong from the V1.9 audit: the sweeps below
re-confirmed session hardening, CSRF, rate limits, tenant scoping on the
checked mutations, webhook signature verification, upload validation, and
generic error handling. This pass found **one real cross-visitor flaw, one
missing feature, one observability gap, one performance gap, and one dead-code
removal** — all fixed, none papered over.

## B. Files changed (diff vs 1.14.1 is exactly these, plus this doc)

- `api/public.php` — chat-message session binding (F1).
- `includes/bookme-11.php` — audit helper + 19 audit calls, 12 indexes,
  `cancelSubscription()` (F2/F3/F4).
- `api/v11.php` — `subscription-cancel` action (F3).
- `views/subscriptions.php` — Cancel button (active subscriptions only) +
  `cancelSub()` JS (F3).
- `api/v2/handlers/` — deleted, all 9 files (F5).
- `includes/bookme-v6.php` — comment updated for the handlers removal (F5).
- `config/config.php`, `VERSION` — version 1.14.2.
- `docs/PRODUCTION_V1142.md` (this file), `CHANGELOG.md` entry.

## C. Bugs fixed

### P2 — Anonymous chat messages could be posted into another visitor's conversation (F1)
- **Issue:** `api/public.php` `chat-message` accepted any caller-supplied
  `session_id` without checking it existed or belonged to the current page.
  A token holder could inject messages into another visitor's session, and
  an unknown id created orphan messages (no FK on `chat_messages`).
- **Root cause:** the widget path never validated the session; the admin
  chat class (`includes/chat.php`) already checks `id + admin_id + page_id`,
  but the public path did not.
- **Fix:** a supplied session must exist and its `page_id` must equal the
  request's `page_id`, else HTTP 400 `Invalid chat session`. New sessions
  are still created the same way when no id is supplied.
- **Regression test:** test_28 F1 (static branch check — the endpoint needs
  a live MySQL config, so it is asserted on the branch code, not a live
  request; stated honestly here).

### P2 — Operations mutations had no audit trail (F2)
- **Issue:** every `BookMe11` mutation (journals, expenses, payroll,
  subscriptions, purchase orders, approvals, deals, branches, stock,
  warehouses, rates, role permissions, branch assignments) wrote no
  `audit_log` row, while the rest of the app (services, campaigns,
  payments, auth) does. Money and approval history was unauditable.
- **Root cause:** the V1.11 module was built standalone and never wired
  into `audit_log()`.
- **Fix:** a private `BookMe11::audit()` helper (guarded by
  `function_exists`, wrapped in try/catch, passing the caller's `$pdo` so
  the audit row shares the mutation's connection) plus one call at each
  mutation's success point. An audit failure can never break a mutation,
  and a failed mutation leaves no audit row (audit is written after
  commit, or inside the transaction for transfers).
- **Regression test:** test_28 F2 — a stub `audit_log` records 7 actions
  across journal/approval/deal/subscription flows.

### P2 — Subscriptions could never be cancelled (F3)
- **Issue:** subscriptions had `status='active'` and a billing run, but no
  cancel path anywhere (method, API, or UI). A business could not stop
  billing a subscription short of deleting data.
- **Root cause:** the V1.11 feature shipped create + bill only.
- **Fix:** `BookMe11::cancelSubscription()` — atomic
  `status='active'`-only update, tenant-scoped, returns false on repeat or
  cross-business cancel; `subscription-cancel` API action (404 on
  not-found/already-cancelled); Cancel button on active rows in the
  Subscriptions view with a confirmation dialog. Billing after cancel
  creates zero charges (tested).
- **Regression test:** test_28 F3 (live cancel, repeat cancel, cross-
  business cancel, billing-after-cancel, API case, view button).

### P2 — Operations tables had no indexes (F4)
- **Issue:** `ensureTables()` created 23 `bm11_*` tables with no indexes
  beyond primary keys, so every tenant-scoped list (journals, expenses,
  charges, PO items, payroll items, deals, approvals) full-scanned.
- **Root cause:** indexes were never added in V1.11.
- **Fix:** 12 indexes on the tenant/join columns (`admin_id` on entries,
  expenses, attendance, subscriptions, transfers, approvals, deals,
  reports; `entry_id` on journal lines; `run_id` on payroll items;
  `subscription_id` on charges; `po_id` on PO items), created in
  try/catch so re-running on an existing database (MySQL has no
  `IF NOT EXISTS` for indexes) is safe.
- **Regression test:** test_28 F4 (index names present via PRAGMA,
  `ensureTables()` re-runnable).

### P3 — Dead code: `api/v2/handlers/` (F5)
- **Issue:** 9 handler files returned arrays and were never included by
  any route, controller, or view (verified by grep; the only reference was
  a historical comment in `includes/bookme-v6.php`).
- **Fix:** deleted the directory; comment updated. No test referenced them.

## D. Architecture changes

None. The layered structure (router → `guard_api()`/`require_auth()` →
service classes → PDO prepared statements → tenant-scoped queries) was
verified and kept. The only structural additions are inside the existing
`BookMe11` class (audit helper, indexes, one method) and one API action.

## E. Security findings — re-verified intact (not re-claimed as new)

- **Authentication/session:** session cookies httponly + SameSite Lax +
  secure on HTTPS (incl. trusted-proxy proto), strict mode, cookies-only,
  login lockout, TOTP 2FA, password-reset rate limit 3/hour, reset tokens
  hashed with 1-hour expiry, session revocation on password change.
- **Authorization/tenancy:** spot-checked mutations are tenant-scoped
  (`update_product` existence check + `admin_id` in UPDATE, `delete_product`,
  media private files require auth + ownership, v11 branch scoping for
  staff, `chargeToInvoice`/`receivePurchaseOrder` admin checks, PO receipt
  validates items before claiming). No unscoped admin mutation was found
  in the sweep.
- **Input:** all checked queries use prepared statements; `$where`/`LIMIT`/
  `OFFSET` interpolations use fixed strings and cast integers; WhatsApp
  verify token is checked before echoing the challenge; OAuth redirect
  URLs come from server config with fixed provider endpoints + PKCE state.
- **Errors:** generic `Throwable` handlers return a safe 500 with
  `error_log`; only app-generated `InvalidArgument`/`DomainException`
  messages reach clients (validation text, not SQL/stack).
- **Uploads/webhooks:** MIME-vs-extension checks, random names,
  per-owner dirs, 10 MB cap; WhatsApp webhook signature-verified with
  256 KB cap; payment webhooks signature-verified and applied explicitly
  only. **No hardcoded secrets found** (grep clean); no SSRF sink found.
- **Deliberately kept, assessed:** wildcard CORS (session cookies are not
  readable under `*`, writes are CSRF-guarded, public catalog embeds may
  rely on it); webhook application stays manual/explicit; no FKs by
  default (V1.10 scripts are the closable path).

## F. Test results

- **New: test_28 — 26/26** (version, dead-code removal, chat binding,
  cancel flow, 12 indexes, audit trail, regressions).
- **Full harness: test_27 — 43/43** (1.14.1 tree, unchanged by this release
  except the version pin it asserts).
- **Lineage suites, all green:** test_16 10/10, test_17 17/17, test_18
  16/16, test_19 20/20, test_20 30/30, test_21 33/33, test_22 17/17,
  test_23 23/23, test_24 34/34, test_25 35/35, test_26 13/13.
- **PHP lint: 273/273** (282 − 9 deleted handlers). **node --check: 13/13
  JS files.** Package-lock still matches package.json (unchanged deps).
- **Not runnable in this VM (stated, not hidden):** MySQL-backed suites,
  Playwright browser/E2E suites, PHP 8.5-only checks (VM: PHP 8.3.6,
  Node 24.22.1, no MySQL, no browsers). Those run in CI on push. A live
  chat-request test needs a MySQL config, so F1 is asserted on branch
  code (see §C).

## G. Production readiness

**CONDITIONALLY READY** — all P0/P1 gates pass on the evidence above; the
conditions are the standing ones: CI run on push (MySQL 9.7.4 + PHP 8.5 +
Node 26 + browser suites), a real-MySQL run, a browser pass on your machine,
and your own provider credentials for any live gateway/OAuth test.

## H. Remaining issues (intentionally left, with reasons)

- Offline POS, shop online checkout (COD only), full server-side
  translation, SAML, and email-delivery guarantees: separate builds, not
  in this audit's scope; each was a deliberate earlier decision.
- GST remains a summary for filing, not a filing. Backup restore remains
  non-atomic for DDL (validate-first + safety backup is the mitigation).
- Core Web Vitals numbers remain PARTIAL (cannot be measured from this VM).
- No schema change in 1.14.2: existing databases need no migration; the
  new indexes are created automatically on first `BookMe11` use.
