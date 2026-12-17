# SuccezoSuite 1.14.1 — LTS platform

Current LTS/stable platform targets (Oct 2026):

- **PHP 8.5.12** — PHP has no LTS track; 8.5 is the current stable branch
  (active support to Dec 2027, security fixes to Dec 2029). `composer.json`
  requires `^8.5`, CI pins `8.5`, and `Dockerfile` uses `php:8.5-apache`,
  so all three already resolve to the latest 8.5 patch, including the
  Oct 2026 security release. Hosts on any older 8.5 patch should update.
- **MySQL 9.7.4 LTS** — the newest LTS line (premier support to Apr 2031).
  CI (`mysql:9.7.4`) and `docker-compose.yml` (`MYSQL_IMAGE` default) now
  use it, replacing the Innovation line 26.7.0.
- **Node 26 LTS** — entered LTS on 28 Oct 2026 (supported to Apr 2029).
  CI pins `26` and `.nvmrc` contains `26`. Node 24 remains a supported
  fallback (maintenance LTS to Apr 2028, patched 24.22.1) if CI hits a
  Node-26-specific issue — pin back to `24` in that case.

**Migration warning — read before moving an existing database.** MySQL
does not support downgrading a data directory in place, and moving from
Innovation 26.7 to LTS 9.7 is a change of track, not an upgrade: never
attach an existing 26.7 (or 8.0) data directory to a 9.7 container.
Move data with a logical dump (`mysqldump`) and restore into a fresh 9.7
instance, then run the full test suite. Fresh installs and CI (which
build a new database every run) are unaffected. The app itself uses only
standard SQL through PDO MySQL — no MySQL-26-specific syntax was found in
the codebase — but the CI run on push is the proof for this release, since
no MySQL server is available in this environment to run it here.

The older PHP 8.5 / MySQL 26.7 notes below are retained as history.

# SuccezoSuite 1.14.0 — upgrade from BookMe V1.14

SuccezoSuite 1.14.0 is BookMe V1.14 rebranded: replace the files, keep
`config/db.php`, `uploads/` and your database. No schema change ships with
this release, and no data or setting is renamed — tables, classes and
`localStorage` keys keep their `bm*` / `bookme*` names on purpose, so an
upgrade cannot orphan existing data. Only fresh installs see the new
"SuccezoSuite" default name; a site with a saved `site_name` keeps it.
If upgrading from before V1.11, also run `database/schema_1_11.sql` once
(plus `schema_1_9.sql` / `schema_1_10.sql` / `schema_1_3.sql` if skipped).

# PHP 8.5 / MySQL 26.7 upgrade

The application now targets PHP **8.5** (tested with **8.5.11**) and MySQL
**26.7.0**, the latest Windows GA download and Docker Official Image tag verified on
20 October 2026. The PHP image follows the current patch in the stable 8.5 series.
MySQL 26.7 is the Innovation series. `MYSQL_IMAGE` can select a different series,
but that combination must be tested separately.

Sources: [PHP Windows releases](https://windows.php.net/downloads/releases/releases.json),
[MySQL downloads](https://dev.mysql.com/downloads/mysql/),
[official MySQL images](https://hub.docker.com/_/mysql).

Oracle also lists [26.7.1 as a Docker-only critical security patch](https://dev.mysql.com/doc/relnotes/mysql/26.7/en/news-26-7-1.html).
The [Docker Official Images manifest](https://raw.githubusercontent.com/docker-library/official-images/master/library/mysql)
still advertises 26.7.0. Container patch provenance and the actual image build/run
remain unverified locally because the Docker engine is unavailable. The successful
Windows tests do not establish that the container has that security update.

## New installation

1. Copy `.env.example` to `.env`. Set distinct strong `DB_PASS` and `DB_ROOT_PASS` values.
2. Run `docker compose up -d --build`.
3. Open `http://localhost:8080/install/` and create the first administrator.
   Database fields are populated from the container environment. Leave the database
   password blank to use `DB_PASS` from the environment.
4. Sign in at `/login.php`. Use Settings to configure business hours, timezone,
   currency, SMTP and integration credentials. Create services in Booking Management.

The installer aliases `/install.php`, `/installer.php`, `/bookme_install.php` and
`/install/installer.php` use the same wizard. A completed installation is locked;
existing administrators cannot be replaced by rerunning setup.

For an existing PHP 8.5 host, install PDO MySQL, mbstring, curl, fileinfo, OpenSSL,
DOM and GD. Zip supports archive features. Create an empty MySQL database, configure
`.env`, make `cache`, `uploads`, `data`, `backups` and `config` writable during setup,
then open `/install/`. The web root is the **repository root**. Apache uses `.htaccess`;
the Nginx example uses PHP 8.5 FPM and routes extensionless requests through `router.php`.

For development, use `php -S 127.0.0.1:8080 router.php`. For unattended setup, set
`BOOKME_ADMIN_EMAIL`, `BOOKME_ADMIN_PASSWORD` (12+ characters) and optionally
`BOOKME_ADMIN_NAME`, then run `php scripts/install.php` against an empty database.

Environment precedence is process variables, `.env`, `config/env.php`, defaults.
Docker sets database variables in the process environment. Runtime configuration
supports empty passwords and boolean `false` correctly.

## Existing installations and data

Changing a container tag is not a data migration. The new Compose file uses
`bookme-db-current-data` to preserve the previous MySQL 8.0 volume. Never attach an
8.0 data directory directly to 26.7, and never use `docker compose down -v` to upgrade.

1. Back up the original database, uploads and configuration. Keep the original
   application and database available for rollback.
2. Restore the backup into an isolated staging environment using the original
   database version. Follow MySQL's supported upgrade path or a reviewed logical
   export/import into a separate 26.7 instance.
3. Compare its schema with `database/schema_current.sql`. The repository previously
   contained several incompatible schemas, so importing a fresh schema over existing
   tables does not upgrade those tables.
4. Run `php scripts/schema-plan.php --output=migration-plan.sql` against the staging
   copy. This command only proposes missing tables/columns. Review identifier widths,
   enums, required fields and indexes separately. In particular, settings must have
   a unique `(admin_id, key_name)` key; normalize NULL global owners and resolve
   duplicate settings before changing that key. Existing ID columns must accept
   the application's string IDs (up to 64 characters).
5. Review and apply the migration on staging, run the checks below, and compare
   record counts and representative bookings/invoices before scheduling cutover.

No live database migration or deployment was performed by this code upgrade.

## Container state and backup boundaries

Compose stores private media, PHP sessions and rate-limit records in separate named
volumes under `/var/lib/bookme`, outside the web root. The image prepares these
directories for the Apache user. Uploads, cache and MySQL retain their existing
named volumes. Container media/session/rate-limit paths are fixed in Compose;
the corresponding `.env` path overrides apply to non-container hosts.
Local `data/media` is excluded from Git and the Docker build context.

For an existing installation, inventory and back up its actual configured media
directory before recreating the application. Move its files to the private media
volume with the same relative owner/file paths and restore Apache-user access;
changing the storage path does not migrate existing files. Preserve legacy
uploads separately until their references are reconciled. Back up the database,
private media, legacy uploads, environment/credentials and installer state as a
matched recovery set. Session and rate-limit state persist through app recreation;
protect these volumes as private data. Do not use volume deletion as an upgrade.

`CRON_SECRET` and `SESSION_LIFETIME` are now forwarded to the application container.
The scheduler's reminder/recovery behavior still needs remediation; configuring
the secret does not establish that scheduled jobs work. Compose rendering can be
validated without a daemon, but image builds, volume ownership on first start,
restart persistence and a complete restore drill remain unverified until tested
with a working Docker engine.

## Verification

`php scripts/check.php` checks PHP version, required extensions and PHP syntax.
`docker compose --env-file .env.example config --quiet` validates Compose without
using real credentials. `python scripts/build-schema.py` regenerates the canonical
fresh-install schema from the legacy module definitions and compatibility mappings.

Against a **disposable** installed database, set `BOOKME_TEST_URL`,
`BOOKME_TEST_EMAIL`, and `BOOKME_TEST_PASSWORD`, then run `python tests/smoke.py`.
It creates test records while checking login, admin views, booking conflicts,
contacts and page publication. Set `BOOKME_TEST_DATABASE` to `DB_NAME` and run
`php tests/domain.php` for invoice/payment, inventory and POS checks; those records
are rolled back. Never run the HTTP smoke suite against production.

With Playwright available, `node tests/browser.cjs` checks actual browser login,
editor block creation, saving and publication using the same test environment
variables. Set `BOOKME_BROWSER_CHANNEL=msedge` to use an installed Microsoft Edge.

Payment capture/refunds, courier bookings, SMTP delivery, WhatsApp, Google and
Microsoft OAuth need valid provider credentials and separate sandbox verification.
Loading their settings pages does not verify those external services.

For a local logical restore drill, stop other fixture writers and run
`python tests/backup-restore.py` with `APP_ENV=test`, matching `DB_NAME` and
`BOOKME_TEST_DATABASE`, loopback `DB_HOST`, the test database credentials,
`BOOKME_MYSQL_BINARY`, `BOOKME_MYSQLDUMP_BINARY` and an existing private
`BOOKME_BACKUP_DIR`. Use client binaries matching the server. The script exports
the explicitly disposable database, creates a separate randomly named restore
database, imports it, and compares all base-table row counts, extended content
checksums and column definitions. It removes only its generated restore database
and retains the dump and SHA-256 manifest in the private backup directory. Never
point this test at a user/production database. This is one database recovery check;
media/configuration recovery, container restarts, old-version upgrades and a
complete deployment restore require separate validation.
# Local SEO and catalog remediation

See [SEO_VALIDATION.md](SEO_VALIDATION.md) for the current validation matrix, local HTTP behavior, production configuration boundaries, and additive `php scripts/upgrade-shop.php` migration for existing databases. The existing business database and `.env` have not been changed by the remediation tests.

