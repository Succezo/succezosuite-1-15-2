# BookMe V1.6 — Missing-function audit

Method: PHP tokenizer scan of every `.php` file (global function calls vs
definitions, so JS, class names and exceptions do not pollute the result),
plus a scan of every `onclick` handler against every `function X(` and
`window.X =` definition in the codebase.

## What was actually missing (all fixed in V1.6)

| Missing function | Where it was called | What happened before | Fix |
|---|---|---|---|
| `csrf_field()` | `pages/integrations.php`, `pages/page-editor.php`, `pages/services.php`, `pages/settings.php` | Fatal error on those legacy pages | Added to `includes/functions.php` (hidden `csrf_token` input, same token as `csrf_token()`) |
| `upsert_setting($pdo, $adminId, $key, $value)` | `pages/integrations.php`, `pages/settings.php` | Fatal error when saving settings | Added to `includes/functions.php` as a wrapper over live `set_setting()` (argument order matched to the call sites) |
| `complete_booking_lifecycle($id, $adminId, $status)` | `pages/bookings.php` (status update) | Fatal error; booking status never updated from that page | Added to `includes/functions.php`: validates status, owner-checks the booking (`admin_id`, not soft-deleted), sets `confirmed_at` / `completed_at` / `cancelled_at`, audits `booking.status_update` |
| `render_block_editor($block, $i)` | `pages/page-editor.php` (every saved block) | Fatal error; saved blocks could not be edited | Added to `includes/functions.php`: renders `blocks[i][type]` + one input per stored field, matching the page's own POST handling and its JS `getBlockHTML` field names |
| `render_team_section($content, $styles)` | `public/render.php` section switch (`team`) | Fatal error on any public page with a team section | Added as a one-line alias to the existing `render_team()`, same pattern as `render_testimonial_slider()` |
| `openFormBuilder()` + create-form UI | `views/form_builder.php` "New Form" button | Button did nothing; the POST handler (`create_form`/`update_form`) had no form to submit to | Added a modal form (name/title/description/field lines/submit button/success message) and wired the dead Edit button to it; field lines are submitted as `fields[]`, exactly what the handler expects |
| `selectBlock()`, `deleteBlock()` | `views/landing_builder.php` server-rendered blocks | Clicking a saved block did nothing; its delete button did nothing (JS defines `selBlock`/`delBlock`) | Added aliases `selectBlock -> selBlock`, `deleteBlock -> delBlock` |
| `showSeoTab()`, `saveSeo()` | `views/landing_builder.php` SEO tab + Save SEO button | Both dead; SEO fields could never be saved from this builder | Added: tab shows `#seo-fields`; Save posts `seo_title`/`seo_description`/`og_image` to the existing `pages/update_landing` API (which already allows those columns), saving the page first if it has no id yet |

## Also fixed as part of the same gap

The five legacy `pages/*.php` files above had **no bootstrap at all**: they used
`$pdo` and `$user` without ever loading them, so even with the functions added
they would still fail when opened directly (the router serves `/pages/*.php`).
Each of the five now starts with `require_once __DIR__ . '/../views/_init.php'`
(the same initializer the admin views use: session, `$pdo`, `$user`, access
check). No other `pages/*.php` file was touched, and no view, API or workflow
was changed.

## What was checked and is NOT missing

- **All other PHP global functions:** after the fixes, the tokenizer scan
  reports zero app-defined functions missing. The remaining names
  (`curl_*`, `mb_*`, `image*`, `simplexml_load_string`, `getallheaders`) are
  PHP **extension** functions, not app code. They need the extensions
  `curl`, `mbstring`, `gd`, `xml` installed — Business 360 already reports
  these in its system check (`includes/bookme-360.php`). They are not
  polyfilled, because a fake `curl_*` would silently break payments,
  shipments and calendar sync.
- **All classes:** no missing class; the only names flagged were
  `DOMDocument`/`DOMXPath` (same `xml` extension, above).
- **All JS `onclick` handlers:** after the fixes, every handler resolves to a
  `function X(` or `window.X =` definition. Remaining flags are DOM/jQuery
  builtins (`getElementById`, `closest`, `stopPropagation`, `print`, …).
  Note: `bm4Calc` and `bm5ModerateReview` looked missing at first but are
  defined via `window.bm4Calc = function …` / `window.bm5ModerateReview = …`.
- **No new tables.** V1.6 is code-only.

## Tests

`~/workspace/tests/test_16.php`: **10/10** — `csrf_field` output, `upsert_setting`
argument mapping (its SQL is MySQL-only `ON DUPLICATE KEY UPDATE`, so on this
SQLite harness it is verified to fail only on that syntax, exactly like the
live `set_setting()` it wraps), lifecycle complete/cancel, cross-admin
rejection, bad-status rejection, audit rows, block-editor output, team
section render. PHP lint on all 9 changed files. JS syntax checked for the
new Form Builder modal and the new Landing Builder functions (the rest of
that file's script contains PHP tags, so it cannot be node-checked as-is —
pre-existing, unchanged).

## Upgrade

Replace files, keep `config/db.php`, uploads and the database. No schema
change, no migration to run. The legacy `pages/*.php` screens now work when
opened directly, but the admin menu still uses the `views/*` screens as
before.
