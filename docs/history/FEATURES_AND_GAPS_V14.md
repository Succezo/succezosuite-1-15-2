# BookMe V1.4 — Flow / Operation Gap Analysis & Fixes

Method: traced each operation end-to-end (not just listed features):
auth → booking → meeting → shop/POS → payment → notification → cron →
integration. Checked: statement handling, column existence against
schema_current.sql, tenant scoping on every read/write, and whether a
written row is ever readable again by its own screen.

## Flows verified as working (no change)
- Booking create/slots/reschedule: overlap check, owner lock, manage
  token, approval-pending status. POS checkout: transaction, invoice,
  stock decrement, session totals. Invoice payment: idempotency key,
  balance guard, paid/partial status. Shop checkout: stock check,
  order items, stock decrement, cart clear. Cron: reminders, complete,
  cleanup, WhatsApp queue (V1.2). 2FA, backup, calendar sync (V1.3).

## Gaps FIXED in V1.4
1. **Meetings schedule was broken (fatal).** `api/v2/api.php` reused
   the INSERT statement to fetch the booking (1 param for 6
   placeholders → fatal), so the meeting was created but no response
   returned, then treated the statement object as the booking row.
   Fixed: separate booking fetch (scoped), meeting INSERT now sets
   `admin_id`, booking update scoped.
2. **Meetings notify spammed all businesses.** Schedule emailed
   every admin/super_admin in the system. Now only the booking's
   admin (in-app + email) and the customer.
3. **Meetings start fatal + IDOR.** `start` used
   `->execute()->fetch()` (fatal) and was unscoped; `reschedule`
   was unscoped. Both now require `admin_id=?` and return 404 when
   the meeting is not yours. (`end` was already scoped.)
4. **V1.2 regression corrected (honest correction).** V1.2 removed
   `deleted_at IS NULL` from the bookings list claiming the column
   did not exist. It DOES exist (`schema_current.sql` line 318, as
   do services/staff `deleted_at`). Removing it re-surfaced
   soft-deleted bookings. Restored in V1.4.
5. **Shipments cross-tenant leak (subdirectory view).** V1.2 scanned
   only `views/*.php`; `views/shipments/index.php` listed ALL
   businesses' invoices in the create-shipment dropdown. Now scoped
   to `$user['id']`.
6. **Resources count was always 0 (V1.2 plan never applied).**
   It counted `resource_bookings WHERE admin_id=?`, but that table
   has no `admin_id` — the try/catch silently yielded 0 forever.
   Now counts via the join `resource_bookings JOIN resource_rooms
   ON resource_id`, the same join the API already uses.
7. **Notifications were written but invisible.** `notify_booking_*`,
   `notify_meeting_invited`, `notify_form_submission` inserted rows
   with no `admin_id`, but the Notifications screen filters
   `admin_id=?` — so they never appeared. All four now record
   `admin_id`; meeting message is the full body (was just the
   subject).
8. **Form submissions emailed every admin.** Now only the form's
   owner (looked up in `forms` / `contact_forms`); unknown form →
   no spam, no row.
9. **Team schedules/time_off IDOR.** `worker_schedules` and
   `worker_time_off` have no `admin_id`; the handlers never checked
   ownership. Now every get/update/list/add verifies the worker
   exists in `service_workers` for that admin.
10. **Resource booking IDOR.** Create never verified the room or
    the booking belonged to the caller. Now both are checked.
11. **Shop category delete touched other businesses.** The
    parent-clearing update had no `admin_id` filter. Now scoped.
12. **WhatsApp send_reminder unscoped.** Any admin could trigger a
    WhatsApp to any business's customer. Now `b.admin_id=?`.
13. **Two stock systems that never synced (operation gap).**
    Products carry `stock_quantity` (POS/inventory) AND `stock`
    (shop). A POS sale left shop stock untouched and vice versa,
    so the same product could be oversold across channels.
    Fixed: `Inventory::adjustStock` and `Inventory::create` now
    keep `stock` in step with `stock_quantity`; shop checkout,
    create and update now keep `stock_quantity` in step with
    `stock`. One-time repair: Tools → Sync product stock
    (`api/v13.php` `sync-stock`, admin-only, audited) sets both
    columns to the LOWER of the two — never increases stock above
    what either system recorded. Check low-stock products after
    syncing and adjust manually if needed; past divergence cannot
    be recovered from the two columns alone, and this doc does not
    pretend otherwise.
14. **Booking failed for services with a stale legacy flag.**
    `BookingService::service()` required BOTH `is_active=1` AND
    `active=1`, but `api/services.php` updates only `active`.
    A service reactivated through that path still failed booking.
    Now `is_active` only — the app standard used everywhere else.
15. **Audit CSV exported only the current page.** It now exports
    the full filtered set (up to 5000) and says so on the button.

## Still honest limits (not code bugs)
- Shop checkout is cash-on-delivery only (online checkout is a
  gateway-redirect build, not a fix). Meeting links are
  Jitsi/Google-Meet-style URLs, not a hosted video service.
  Full server-side translation remains a per-view migration.
  Backup restore is not atomic for DDL (V1.3).
