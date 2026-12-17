# BookMe V1.7 — Fix-all audit

Scope: every remaining issue found by a fresh system-wide sweep, fixed
additively. No view, API or workflow was rewritten; no new tables.

## Fixed (with file evidence)

1. **Cross-business shop reviews (security).** `api/shop.php`
   `list_reviews_admin`, `approve_review`, `delete_review` required a login
   but never checked ownership — `product_reviews` has no `admin_id`, so any
   admin could list/approve/delete any business's reviews. All three are now
   scoped through the review's product (`JOIN products … p.admin_id = ?`);
   a review from another business now returns 404 and is untouched.
   Every other shop admin action was already scoped and was left alone.
2. **Checkout hardening.** `api/shop.php` `create_order`: stock decrement,
   `stock_quantity` sync, coupon `used_count` and the `payment_method='cash'`
   update now carry `admin_id = ?` (they already belonged to that checkout's
   single store; this closes the gap if a cart item were ever spoofed).
3. **Ticket reply leak.** `api/v2/handlers/marketing.php`
   `add_ticket_reply` inserted a reply and bumped `last_reply_at` for any
   ticket id. It now owner-checks the ticket first and returns an error for
   other businesses' tickets. `update_ticket` and schedules were already
   owner-checked (V1.4).
4. **Shipments create never ran (fake success).** `views/shipments/index.php`
   posts `action=create` in the FormData body, but `api/shipments/index.php`
   read only `$_GET['action']`, so every create fell through to the default
   branch, which returns `success: true` with an endpoints list — the UI
   then announced "Shipment created! AWB: undefined". The API now reads
   `$_GET['action'] ?? $_POST['action']`.
5. **Payment Gateway Settings never saved.** `views/payments/index.php`
   posted FormData to `/api/settings/update`, which does not exist (the
   catch-all settings API only accepts PUT JSON at `/api/settings`), and
   sent an empty CSRF token: it read `$_SESSION['csrf_token']`, a key no
   code ever sets — the real token is `$csrfToken` (`$_SESSION['csrf']`).
   The form now PUTs JSON to `/api/settings` with the real token and shows
   an error on failure instead of silently doing nothing.
6. **Empty CSRF tokens elsewhere.** `views/shipments/index.php` sent the
   same never-set `$_SESSION['csrf_token']` (its create call requires a
   token, so it would 403). Both forms now use `$csrfToken`. No other file
   uses that dead session key.
7. **Industry Themes was a dead screen.** `views/themes.php` is a complete
   admin page, but it was not in `admin.php`'s `$allowedViews`, so
   `?view=themes` returned 404. It is now listed. Three more bugs in the
   same page: its apply action never verified CSRF (now `verify_csrf()`);
   its service insert used a `status` column that does not exist on
   `services` (schema has `is_active`/`active`), so every apply failed and
   rolled back (now `is_active`); and re-applying a theme duplicated its
   services (now skipped when a same-named service already exists for that
   admin, matching the V1.5 industry-template rule).
8. **Latent unscoped helpers.** `includes/landing.php` `Landing::update()` /
   `delete()` updated/deleted by id alone. No current caller uses them, so
   no behaviour changed: they now accept an optional admin id and filter
   by it when given.
9. **Defense in depth.** `api/campaigns.php` final status update (on a
   freshly created campaign id) now also carries `admin_id = ?`.

## Checked and found clean (not changed)

- Full PHP lint on every file; tokenizer missing-function scan from V1.6
  still clean (only PHP extension functions remain flagged).
- All `admin.php` allowed views have a file; all nav links resolve.
- All other admin POST views verify CSRF (WhatsApp posts through its API,
  which guards CSRF itself).
- `views/bookings.php`, `views/form_builder.php`, shop products/orders/
  coupons/categories, integrations, schedules and campaigns are all
  admin-scoped; the unscoped-looking queries in the sweep were either
  multi-line SQL (scope in a later fragment), public read endpoints, or
  freshly generated ids.
- Public shop links `view=cart` / `view=checkout` are handled by `shop.php`
  itself, not by the admin router — not dead links.

## Honest limits that are NOT fixes (unchanged)

- Shop checkout is still cash-on-delivery only; online checkout is a
  gateway-redirect build, not a fix.
- Full server-side translation of every view sentence does not exist;
  translation remains the JS sidebar/common-words layer.
- Calendar sync, Razorpay check and FX still need the business's own
  OAuth connection / live keys in production; without them they report
  not-configured rather than fake success.
- Backup restore is still not atomic for DDL; webhook order application
  stays manual/explicit by design; TOTP secrets stay in the DB by
  necessity (see V1.3 notes).

## Tests

`~/workspace/tests/test_17.php`: **17/17** — scoped review approve/deny,
shipped SQL text for all scoped statements, ticket owner check, shipments
POST action, themes allowed-view/CSRF/column/dedupe, payments endpoint +
token, shipments token. V1.6 suite still passes **10/10**. Diff vs V1.6:
only 10 files changed plus version/docs.
