# BookMe v3 — 3D Motion + Deeper Modules

**Scope kept exactly as asked:** same app, same modules, same database — only
enhanced. No v2 file was rewritten, no v2 API changed, no data migrated.
Everything new is additive, and turning it off leaves a fully working app.

## Install (existing v2 install)

1. Replace your files with this folder (keep your `config/db.php` and `.env`).
2. Run the new tables once — or skip this step, they are created
   automatically on first use by `includes/bookme-v3.php`:
   ```bash
   mysql bookme < database/schema_v3.sql
   ```
3. Open **Admin → Experience Studio** (`/admin.php?view=experience`).
4. Done. No composer, npm or rebuild step is required. The v3 CSS/JS are
   plain files, not a build artifact.

## What changed, visually

| Area | Before (v2) | v3 |
|---|---|---|
| Admin + POS | Flat cards, static sidebar | 3D tilt cards with glare (`data-tilt`), gradient orbs, scroll reveals, counting KPIs, 3D pressable buttons (`btn-3d`) — via `templates/layout.php` + `layout_end.php`, so **every** admin view and POS gets it |
| Dashboard | Static numbers | Animated counters, 3D KPI cards, plus a v3 row: waitlist / pending reviews / average rating / loyalty customers |
| Public homepage | Static hero, flat service cards | Animated gradient orbs, trust marquee, 3D service cards, 3D booking card, depth-focus inputs, a pulsing Confirm button, and a 3-step booking progress indicator (visual only — the existing submit handler is untouched) |
| Everywhere | — | Motion toggle, and **Ctrl / Cmd + K** module search in admin |

**Motion off really means off.** The toggle (admin topbar + Experience
Studio) stores `bookme-motion: off` in the browser, and
`prefers-reduced-motion` is honoured automatically. With motion off, tilt,
orbs, marquee, shine and reveals are all disabled — content is unchanged.

## What got deeper, module by module

- **Bookings** — waitlist for full days (one waiting entry per customer /
  service / day, duplicates rejected with 409); reschedule and cancel with a
  reason, recorded in `bm3d_booking_history`; **smart slots**: the v2 slot
  engine (business hours, staff schedules, advance notice, booked times) is
  reused, then slots are ranked so a slot next to an existing booking is
  flagged `best` — it keeps the day compact instead of leaving orphan gaps.
  If nothing is adjacent, the earliest slot is best.
- **Services** — add-ons (`bm3d_service_addons`) priced at booking time
  (`bm3d_booking_addons`), so an add-on price change never rewrites history.
- **Shop & POS** — packages (`bm3d_packages`: N sessions for one bundle
  price) with remaining credits (`bm3d_package_credits`) and a quote API
  that shows the saving vs buying sessions singly.
- **CRM** — customer notes by kind (`preference` / `allergy` / `vip` /
  `note`), and loyalty: 1 point per ₹/$10 spent, visits counted.
- **Finance** — deposit calculator, default 20% of price
  (`BookMeV3::depositFor()`), exposed as `?action=deposit`.
- **Marketing** — reviews are stored as `pending` and only counted/shown
  once `approved`. Nothing auto-publishes. Average rating counts approved
  reviews only.

## New API — `api/enhancements.php` (JSON)

| Call | Auth | Notes |
|---|---|---|
| `GET ?action=smart-slots&service_id=&date=&staff_id=` | public | Slots + `score` + `best` flag |
| `GET ?action=package-quote&service_id=&sessions=5&package_price=` | public | Saving + deposit |
| `GET ?action=deposit&price=&percent=20` | public | Rounded to 2 decimals |
| `GET ?action=extras` | admin | Waitlist / pending reviews / avg rating / loyalty |
| `GET ?action=waitlist` / `?action=reviews&status=pending` | admin | Lists for Experience Studio |
| `POST action=waitlist` / `action=review` | public, CSRF + 10/min/IP rate limit | Admin is taken from the service, never from the client |
| `POST/PATCH action=reschedule` | admin, CSRF | Delegates to v2 `BookingService::reschedule`, then writes history |
| `POST/PATCH action=cancel` | admin, CSRF | Sets `cancelled_at` when the column exists, otherwise just status |
| `POST action=note` / `action=loyalty` | admin, CSRF | Customer note / loyalty accrual |

Errors are 400 / 403 / 404 / 409 with a message — never a stack trace.
A missing v3 table degrades to an empty result, never a 500.

## New / changed files

- **New:** `css/bookme-3d.css`, `js/bookme-3d.js`,
  `includes/bookme-v3.php`, `api/enhancements.php`,
  `database/schema_v3.sql`, `views/experience.php`, this file.
- **Changed (small, surgical):** `templates/layout.php` (CSS link + nav),
  `templates/layout_end.php` (JS link), `admin.php` (allow `experience`),
  `includes/authorization.php` (manager / marketer / viewer may open the
  read-only Studio), `views/dashboard.php` (3D KPIs + v3 row),
  `index.php` (public homepage: orbs, marquee, 3D cards/inputs/buttons).
- **Unchanged:** every other v2 file, API, schema and workflow.

## Honest limits

- Custom landing pages rendered by `Landing::renderPage()` keep their own
  blocks/CSS on purpose — restyling them globally could break user designs.
  The default homepage (no custom blocks) gets the full v3 treatment.
- 3D tilt is desktop-pointer only; touch devices get the same cards without
  tilt, plus tap feedback from the 3D buttons.
- The v3 tables use `VARCHAR` ids and no foreign keys, because v2 schemas
  mix `CHAR(32)`, `VARCHAR(24)` and `VARCHAR(64)` ids — strict FKs would
  break some installs.
- Reviews have an approve/hide workflow in data (`status`) but no admin
  approve button yet — approve by setting `status='approved'` in
  `bm3d_reviews`, or ask for that button as the next step.
- No live payment, WhatsApp or calendar vendor was added: v3 deepens the
  modules in scope instead of adding new integrations.
