# Upgrade verification — 17 October 2026

Runtime: PHP **8.5.11**, MySQL Community Server **26.7.0**. Tests used isolated
application copies and disposable databases. The original `.env` and live data
were not changed.

| Check | Result |
| --- | --- |
| PHP syntax and required extensions | 187 PHP files pass `php scripts/check.php` |
| Fresh schema installation | All 144 tables import on MySQL 26.7.0 |
| Web installer | Creates the administrator, redirects to login and locks subsequent setup |
| Final clean installation | CLI installation succeeds with the final schema |
| Schema comparison after clean install | No missing tables or columns |
| HTTP regression suite | 63 checks pass, zero failures |
| Admin view rendering | All 27 admin views render without PHP warnings/fatal errors |
| Booking workflows | Service creation, admin walk-in creation/deletion, public availability/booking, conflict rejection and management links pass |
| Forms | Definition persistence, public rendering, submission storage and required-field validation pass |
| Landing pages | Create/update/list/publish work; JSON block/theme data survives storage |
| Billing/POS | Invoice arithmetic, initial/final payments, stock adjustment, server prices, sales reporting and oversell rejection pass |
| Browser test in Microsoft Edge | Login, calendar rendering, editor block creation/properties/save and published page pass without JavaScript exceptions |
| Docker Compose configuration | `docker compose --env-file .env.example config --quiet` passes |

The regression commands are in [UPGRADE.md](UPGRADE.md), with their implementations
in `tests/smoke.py`, `tests/domain.php` and `tests/browser.cjs`.

## Remaining verification boundaries

On 19 October, the Nginx examples were adjusted so virtual PHP routes such as
`/billing/view.php` reach the shared router. This configuration change has been
inspected but not run under Nginx locally.

- The Docker engine is unavailable on this machine. Image build, Apache startup
  and full Compose startup have not been executed. Native PHP/MySQL tests and
  Compose configuration validation passed.
- Payment capture/refunds, courier bookings, SMTP delivery, WhatsApp, Google and
  Microsoft OAuth require provider credentials and separate sandbox tests.
- Rendering an admin view is smoke coverage; it does not verify every operation
  advertised by that module or every role/tenant scenario.
- Existing database conversion and deployment were not performed. The schema
  planner only proposes additive changes; review key/type/data transformations
  against a restored staging copy before any cutover.
