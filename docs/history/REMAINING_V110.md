# BookMe V1.10 — V1.9 remaining issues, fixed

V1.9's "Remaining issues" section listed five items. Four are closed in
full below; the fifth group (standing limits) is addressed item by item,
with the ones that are design decisions or need external credentials
named as such rather than papered over.

## Closed

### 1. Booking state machine (was: cancelled -> confirmed allowed)
`BookingService::allowedTransitions()` is now the single definition:
pending -> confirmed/completed/cancelled/no_show;
confirmed -> completed/cancelled/no_show;
completed/cancelled/no_show -> nothing.
Enforced in: `api/bookings.php` (409), `complete_booking_lifecycle()`
(returns false), enhancements cancel (409), customer manage-link cancel
(plain message, no update), and `BookingService::reschedule()` (terminal
bookings cannot be rescheduled; previously only cancelled was blocked).
Cron's confirmed -> completed step is an allowed transition and is
unchanged. A mistakenly cancelled booking is corrected by creating a new
booking — the customer is not silently told a cancelled booking is live
again.

### 2. Fake success on missing rows (was: only order endpoints tightened)
Live paths now 404 on a missing record: shop product/category/coupon
deletes and updates, v2 landing-page soft-delete (also now filters
`deleted_at IS NULL`, so deleting an already-deleted page 404s).
Updates use an existence check, not `rowCount()`, because MySQL reports
0 affected rows for a no-op update — using `rowCount()` there (as V1.9
did for orders) would 404 a perfectly valid no-op edit. `update_order`
was corrected to the existence check for the same reason.
Note: the v2 `handlers/` files were checked and are dead code (they
return arrays and are never included by any dispatcher), so their
delete functions were not "fixed" — fixing dead code would have been
cosmetic. The live endpoints above are the ones that matter.

### 3. WhatsApp retry ladder (was: failed rows terminal, unconfigured rows retried every cron run)
Failures: 2-minute backoff, then 4-minute backoff, then terminal on the
3rd failure. Unconfigured-provider rows: 15-minute backoff, attempts
unchanged (they must not become terminal just because the provider is
not configured yet). Pre-ladder failed rows with attempts < 3 are
recovered once. Migration `database/schema_1_10.sql` adds `retry_at`
(fresh installs include it); without the column the old behaviour is
kept, never broken. Stale `sending` claims (V1.9) are unchanged.

### 4. Foreign keys (was: no FKs, application-enforced only)
Blindly adding FKs to an existing database fails on orphans and can lock
tables, so V1.10 does it the safe way:
- `scripts/check-integrity.php` (CLI only): orphan counts for 13
  relations, changes nothing, exit 1 if orphans exist.
- `scripts/add-foreign-keys.php` (CLI only): dry run by default; refuses
  to alter anything while orphans exist; `--apply` adds 12 FKs one by
  one, each reported added/exists/failed. Actions per relation:
  RESTRICT for bookings/services/admins/invoices/payments (a delete must
  be blocked), SET NULL for products.category_id (matches the existing
  delete-category behaviour of nulling the reference), CASCADE for
  reviews/cart/queue rows (meaningless without their parent).
All keys are VARCHAR(64), matching the parent primary keys.

### 5. Backup restore (was: not atomic for DDL)
MySQL DDL atomicity cannot be changed by app code, so V1.10 applies the
correct mitigations: (a) validate-first — any disallowed statement in
the file aborts the whole restore, where V1.9 skipped disallowed
statements and applied the rest, leaving a half-restored database;
(b) a safety backup of the current database is written to `backups/`
before anything is replaced, and the restore aborts if that write fails.

## Found while fixing (P1)
Shop category and coupon edits never worked. `update_category` and
`update_coupon` bound one parameter too few: the SQL has
`WHERE id=? AND admin_id=?` but only the id was bound. With the app's
`ATTR_EMULATE_PREPARES=false`, MySQL native prepares error on the
mismatch; other drivers silently update 0 rows. Either way the admin UI
reported success and nothing changed. Both now bind `admin_id` and 404
on a missing record. (Proven with a PDO simulation: the old shape
updates 0 rows; the new shape updates the row.)

## Not changed, with reasons
- **Webhook auto-apply:** deliberately manual. Verified + amount-matched
  + idempotent explicit apply is the safe design for payment events.
- **Online shop checkout:** a gateway-redirect build needing the
  business's own live credentials. No credentials were supplied, and
  building a checkout that cannot be tested against a live gateway
  would be fake functionality.
- **Full server-side translation:** a per-view migration, not a fix.
- **Live calendar/Razorpay/FX:** need the business's own OAuth/live keys;
  they report not-configured honestly without them.

## Tests
`~/workspace/tests/test_20.php`: **30/30** — all 13 state transitions +
reschedule guards, param-bind fixes, delete/update 404s, restore
abort + safety backup, WA ladder simulation (1st/2nd queued, 3rd
terminal), migration + FK script presence.
Regressions: test_19 **20/20**, test_18 **16/16**, test_17 **17/17**,
test_16 **10/10**, full PHP lint clean.
Upgrade: replace files, keep `config/db.php`, uploads, database; run
`database/schema_1_10.sql` once on an existing database (and
`schema_1_9.sql` if upgrading from before V1.9); optionally run
`php scripts/check-integrity.php`, then `php scripts/add-foreign-keys.php --apply`.
