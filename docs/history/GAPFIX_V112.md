# BookMe V1.12 — Gap check, missing features fixed, professional wiring

## How the gaps were found

V1.11 added a large surface (branches, journals, payroll, subscriptions,
purchase orders, warehouses, approvals, deals, rates, portal, saved
reports). This pass traced each of those features from the screen to the
database and asked one question per feature: can an admin actually use
it, end to end, without hand-calling an API — and does it validate its
inputs against the business that owns them? Every gap below failed one
of those two tests in code.

## Gaps found and fixed

### 1. Features that existed only as API actions
- Branch stock and warehouse transfers: API-only. Now forms in
  `views/branches.php`.
- Purchase order creation and receipt: the Subscriptions view said
  "created via the API". Now a real form plus per-order Receive buttons.
- Deal stage moves and approval decisions: API-only. Now Won/Lost and
  Approve/Reject buttons in `views/pipeline.php`.
- GST summary and currency conversion: computed but never displayed.
  Now cards in `views/accounting.php`.
- Saved reports: could be saved and listed, never run. New
  `report-run` action (revenue/bookings/inventory/deals, each degrading
  to zero on a missing source) plus a runner card in `views/reports.php`.
- Subscription charges: created by billing runs but led nowhere. New
  `charge-to-invoice` action (atomic due-only claim) plus buttons in
  `views/subscriptions.php`.

### 2. Features that were not connected to real flows
- Branches were never recorded on bookings, so the per-branch report
  could only ever show zero. `BookingService::create()` now accepts and
  validates `branch_id`, with a fallback insert for databases without
  the migration column.
- Branch scoping was recorded (user-branch assignments) but never
  enforced. The v11 API now filters branch listings/reports to assigned
  branches for staff-role logins with assignments.

### 3. Validation gaps (accepted input that should have been rejected)
- Branch stock, warehouse transfers, purchase orders: any product id
  accepted, including another business's or a deleted product's. Now
  admin-scoped product checks everywhere.
- Journals: any account code accepted, including typos. Now validated
  against the business's chart of accounts.
- Expenses: any branch id accepted. Now validated.
- Payroll: any staff id accepted. Now validated against the business's
  staff table.
- PO receipt: the order was claimed as received before its items were
  checked, so a bad item could leave the order "received" with no stock
  moved. Validation now happens before the claim, inside the
  transaction.

## What was checked and found sound (not changed)

- V1.11 safety properties re-verified: journal balance rule, subscription
  billing idempotency, approval/PO/deal terminality, payroll net
  computation, transfer stock checks, portal two-factor lookup.
- Invoices carry `created_at`, `customer_email`, `customer_phone`, so
  the portal, GST summary, and revenue forecast queries are valid
  against the real schema (checked, not assumed).
- The v2 `handlers/` files remain dead code and were not "fixed".

## Tests

`~/workspace/tests/test_22.php`: **17/17** — all six validation
rejections, charge-to-invoice + double-conversion rejection, branch
scoping filter, all four saved-report types running, missing-report
rejection, booking branch code presence.
Regressions: test_21 **33/33**, test_20 **30/30**, test_19 **20/20**,
test_18 **16/16**, test_17 **17/17**, test_16 **10/10**, full PHP lint.
Not run here (standing limits): real-MySQL run, browser pass on the
owner's machine, live gateway charge.

## Upgrade

Replace files, keep `config/db.php`, uploads, database. Run
`database/schema_1_11.sql` once if upgrading from before V1.11 (plus
earlier migrations as applicable). No new V1.12 schema is required:
all V1.12 state uses V1.11 tables.
