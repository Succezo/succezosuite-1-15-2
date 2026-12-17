# Local sandbox test run — 20 October 2026

Follow-up on **21 October 2026**: the shared appearance update passed **54/54 integrated commands**, including 16 Light/Dark/System browser checkpoints. The sandbox profile now explicitly aligns its PHP timezone to MySQL's local Asia/Kolkata calendar. The application/data paths and demo credentials below are retained; the original process ID is historical. See [APPEARANCE.md](APPEARANCE.md) for the updated visual previews, full run and testing notes.

Result: **PASS for the executed local test matrix. Overall production readiness remains NOT READY.**

The app is running at **http://127.0.0.1:8096/login.php**.

Local demo account only:

- Email: `sandbox@example.test`
- Password: `Sandbox-local-only-583927!`

## Environment and isolation

| Item | Actual run |
|---|---|
| PHP | 8.5.11 |
| Database | MySQL 26.7.0, loopback port 13361 |
| Node | 22.23.2 |
| Browser | Installed Microsoft Edge through Playwright |
| Test database | `bookme_sandbox_7881c2ade23f`, freshly created and installed |
| App copy | `C:\Users\premk\.cache\bookme-validation\sandbox_7881c2ade23f\app` |
| Private test storage | Separate media, session, rate-limit and artifact directories under the sandbox folder |
| HTTP binding | `127.0.0.1:8096`, sandbox PHP process 28996 when verified |

This provides application/data isolation and a separate local HTTP instance. It shares the installed MySQL server and runtime binaries; Node dependencies are linked from the workspace. It is not an OS/container security boundary. Existing servers on ports 8094/8095 were left running. Existing application databases and local configuration were not migrated or overwritten. Source `.env` files, installer state, private uploads, backups and installer-written database credentials were excluded from the copy. Test records are synthetic.

## Executed checks

| Check | Result |
|---|---|
| Fresh database installation | Passed; 144 tables |
| Full repository validation | **52/52 commands passed in 183.2 seconds**, exit 0 |
| Sandbox PHP syntax/extension check | 245 PHP files passed on PHP 8.5.11 |
| New environment-loader regression | 8 checks passed |
| Migration regression | 19 checks passed |
| HTTP smoke suite | 63 checks passed |
| Billing policy and failure handling | 23 checks passed, plus synchronized payment races and real browser form/replay checks |
| OAuth HTTP boundaries | 45 checks passed, including configured origin under a forged Host header |
| Other included suites | Authentication/session/rate limits, roles, cross-business isolation, POS, contacts, shipments, chat, WhatsApp signatures, local SMTP, uploads, payment/refund fixtures, SEO, accessibility, shop and observability passed |
| Asset build | Passed; Browserslist printed a non-fatal outdated-data warning |
| Screenshot browser journey | Dashboard, bookings, billing, media and public homepage returned HTTP 200; no JavaScript exceptions with the permitted calendar asset available |
| Logical backup/restore | **144 tables, 40 rows** restored into a separate generated database; column definitions, row counts and extended content checksums matched; exit 0 |

The 52 total counts commands, not individual assertions. The restore database was removed after verification; the source sandbox database, SQL dump and checksum manifest were retained. The app remains running for manual use.

## Defects and limitations observed during this run

1. **Fixed: process-only APP_URL was ignored in a clean installation.** The initial full run failed its OAuth trusted-origin assertion. The loader enumerated only declared default/dotenv/legacy keys, and `APP_URL` was absent from the defaults. Adding its explicit empty default makes the supplied process value load correctly. A new environment regression failed before the fix and now passes. The original failed run log is retained. `config/environment.php` is the only production PHP file changed for this run; the test, validation runner and CI definition were updated as well. Ten final application/schema/test/CI entry files were hash-compared against the workspace.
2. **Open: booking calendar requires an external CDN.** A supplemental screenshot probe with all external requests blocked could not render the calendar. `views/bookings.php` loads FullCalendar from `https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.js`. The final screenshot journey permits this exact static asset and local requests, and blocks other origins. The ordinary regression suite passed with network access. Offline calendar support and self-hosting that dependency remain open; the initial restricted-network failure is retained.
3. The performance checks are local single-sample browser measurements, not a concurrent load test or a Hostinger capacity guarantee. Hostinger MariaDB and LiteSpeed were not exercised. Provider-fixture tests do not establish real payment, courier, OAuth, WhatsApp or mail delivery. No real business credentials were configured in this fresh database.
4. Scheduling, meeting integration, legacy POS refund reconciliation and other acceptance gates in [PRODUCTION_REMEDIATION.md](PRODUCTION_REMEDIATION.md) remain open. A passing local test matrix does not establish that every application feature is complete.

Local mobile laboratory measurements (390px, 4x CPU slowdown, no network throttling):

| Route | LCP | CLS |
|---|---:|---:|
| `/` | 652 ms | 0 |
| `/p/seo-about` | 1208 ms | 0 |
| `/shop` | 772 ms | 0 |
| `/shop/product/consultation-package` | 1708 ms | 0.0002643 |

## Evidence

- [Final full validation log](<C:/Users/premk/.cache/bookme-validation/sandbox_7881c2ade23f/artifacts/validation-final.log>)
- [Initial failed validation log](<C:/Users/premk/.cache/bookme-validation/sandbox_7881c2ade23f/artifacts/validation.log>)
- [Focused OAuth regression](<C:/Users/premk/.cache/bookme-validation/sandbox_7881c2ade23f/artifacts/oauth-regression.log>)
- [Final browser journey results](<C:/Users/premk/.cache/bookme-validation/sandbox_7881c2ade23f/artifacts/browser-demo.json>)
- [Restricted-network probe failure](<C:/Users/premk/.cache/bookme-validation/sandbox_7881c2ade23f/artifacts/browser-demo.log>)
- [Restore result](<C:/Users/premk/.cache/bookme-validation/sandbox_7881c2ade23f/artifacts/backup-restore.log>) and [checksum manifest](<C:/Users/premk/.cache/bookme-validation/sandbox_7881c2ade23f/artifacts/bookme_restoretest_41557d9f64677c7d.manifest.json>)
- [Final source fingerprints](<C:/Users/premk/.cache/bookme-validation/sandbox_7881c2ade23f/artifacts/source-snapshot-final.json>)
- [Dashboard screenshot](<C:/Users/premk/.cache/bookme-validation/sandbox_7881c2ade23f/artifacts/dashboard.png>) and [booking calendar screenshot](<C:/Users/premk/.cache/bookme-validation/sandbox_7881c2ade23f/artifacts/bookings.png>)
- [Sandbox server log](<C:/Users/premk/.cache/bookme-validation/sandbox_7881c2ade23f/artifacts/server.log>)

## Reproduce against this disposable sandbox

The sandbox server must already be running. These commands mutate its test data; use this dedicated sandbox only.

```powershell
. 'C:\Users\premk\.cache\bookme-validation\sandbox_7881c2ade23f\run-environment.ps1'
Set-Location 'C:\Users\premk\.cache\bookme-validation\sandbox_7881c2ade23f\app'
& 'C:\Users\premk\AppData\Local\Programs\Python\Python312\python.exe' scripts/validate.py
```

If the sandbox server has stopped, load the same environment, change to the same app directory and run `& $env:BOOKME_PHP_BINARY -S 127.0.0.1:8096 router.php` in a separate terminal. Do not start a second instance on an occupied port. The private environment script contains only this run's local test credentials and paths.


## 2026-10-21: Business branding and storefront enhancement

Added owner-scoped brand-image uploads, business presentation controls and shared public SEO defaults/visibility. Fixed hidden shop administration content, browser-only shop settings, business-scoped search, currency display, cart stock error reporting, checkout tax/shipping previews and physical-delivery address validation. Checkout exposes the supported cash-on-delivery path. See `BRANDING_AND_STOREFRONT.md` for configuration, implemented behavior and limitations.

Fresh verification: 55/55 quality-gate commands passed in 281.0 seconds; 249 PHP files linted; 26 focused browser checks passed, including brand isolation, safe upload/removal, defaults, visibility, search, mobile accessibility and a persisted order. Existing appearance checks also passed. Final evidence: `C:\Users\premk\.cache\bookme-validation\sandbox_7881c2ade23f\artifacts\branding-verified.stdout.log` and corresponding stderr log. Local mobile LCP: 744/456/476/488 ms on home/about/shop/product; CLS 0. Source/sandbox hashes are recorded in `artifacts/branding-source-manifest.json`.

Sandbox PHP and MySQL were restored after an interrupted earlier run and remain available at http://127.0.0.1:8096 (MySQL 127.0.0.1:13361). This scoped result does not close the broader production backlog, validate live payment providers, or certify Hostinger/MariaDB deployment.
