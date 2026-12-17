# BookMe V1.11 — Advanced business operations (Tier 1 + Tier 2 + Tier 3)

This release implements the gap analysis given on 2026-10-28, in the
order promised there: Tier 1 first, then Tier 2, then Tier 3. It is
additive only: every new record lives in a `bm11_*` table created on
demand, and no existing module, endpoint, or business rule was changed.

## Tier 1 — what blocks advanced operations

| Gap | What was built | Where |
|---|---|---|
| Multi-location | Branches (CRUD), per-branch stock, per-branch booking report | `views/branches.php`, `api/v11.php`, `schema_1_11.sql` (bookings.branch_id) |
| Real accounting | Double-entry journals (unbalanced rejected), chart of accounts, trial balance, P&L, balance sheet | `views/accounting.php`, `BookMe11` |
| Expenses | Expense records (date, category, vendor, amount, branch, note) | Accounting view + API |
| Payroll | Attendance + payroll runs, net computed server-side, never negative | `views/payroll.php` |
| Online payments + subscriptions | Subscriptions (weekly/monthly/yearly), billing runs recording charges as 'due' only, Razorpay order initiation from the business's own Settings keys | `views/subscriptions.php` |

## Tier 2 — operations depth

| Gap | What was built |
|---|---|
| Procurement | Purchase orders; atomic receive (double-receive rejected) that syncs both stock columns and records a Purchases expense |
| Warehouses | Warehouse stock + inter-warehouse transfers in one transaction, insufficient-stock rejection |
| Approvals | Generic requests (discount/refund/expense/price change/PO) with atomic pending-only decisions |
| CRM pipeline | Deals with six stages, won/lost terminal, probability-weighted forecast |
| Forecasting + reports | Revenue forecast (12 months of paid invoices, average + trend) and saved report definitions |

## Tier 3 — scale and compliance

| Gap | What was built / honest limit |
|---|---|
| Multi-currency | Stored rates + conversion; missing rate throws, never silent 1:1 |
| Granular access | Custom role permission definitions + per-user branch assignment (v11 APIs); existing guards unchanged |
| GST | Monthly summary (taxable value, tax, invoice count) — summary for filing, NOT a filing |
| Customer portal | Public `/portal.php`, email + phone must both match, own records only |
| Offline POS | NOT built — caching the POS page would serve stale prices/stock; true offline needs an IndexedDB queue + conflict handling (separate build) |
| Full server-side translation, webhook auto-apply, shop online checkout | Unchanged from V1.10, for the same stated reasons |

## Safety properties (all tested)

- Journals: debits == credits within 0.01, else rejected; trial balance
  joins through the entry so one admin's lines cannot leak into another's.
- Subscriptions: billing runs are idempotent per day; charges are 'due',
  never 'paid'.
- Approvals, PO receipt, deal closure: terminal states cannot be
  re-decided, re-received, or reopened (atomic status claims).
- Payroll: net pay computed server-side, negative nets rejected.
- Transfers: source stock checked inside the transaction.
- Portal: two-factor lookup (email + phone), own records only.
- Upserts are portable across MySQL and SQLite (a MySQL-only upsert
  syntax was caught by the test suite and replaced).

## Tests

`~/workspace/tests/test_21.php`: **33/33** — journal balance/rejection/
tenant isolation, P&L/balance sheet, expenses, payroll nets, subscription
billing idempotency + due-only charges, approval atomicity, deal
terminality + weighted forecast, forecast math, currency conversion +
missing-rate failure, online payment with/without keys, portal
degradation, warehouse transfer + over-stock rejection, branch stock,
PO receive + double-receive rejection + dual stock sync.
Regressions: test_20 **30/30**, test_19 **20/20**, test_18 **16/16**,
test_17 **17/17**, test_16 **10/10**, full PHP lint clean.
Not run here (standing limits): real-MySQL run, browser pass on the
owner's machine, live Razorpay order creation (needs the business's own
live keys; the injected-gateway test proves the code path, not a live
charge).

## Upgrade

Replace files, keep `config/db.php`, uploads, database. Run
`database/schema_1_11.sql` once on an existing database (plus
`schema_1_9.sql`/`schema_1_10.sql` if upgrading from before V1.9/V1.10).
All other V1.11 tables are created automatically on first use.
