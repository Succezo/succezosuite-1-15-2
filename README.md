# SuccezoSuite 1.15.2

**A self-hosted PHP business platform for bookings, sales and operations.**

[Visit Succezo](https://succezo.com/) · [Deployment](DEPLOY.md) · [Upgrade notes](UPGRADE.md)

![PHP](https://img.shields.io/badge/PHP-8.5-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/Database-MySQL-4479A1?logo=mysql&logoColor=white)

## Overview

SuccezoSuite brings booking, landing pages, shop and point-of-sale workflows together with CRM and business operations. It continues the BookMe codebase and retains internal identifiers for upgrade compatibility.

## Install a new site

Requirements are listed in [composer.json](composer.json), including PHP 8.5 and the required extensions. Configure an empty MySQL database and deploy the repository to a PHP-enabled web server.

1. Configure database access using the installer or local environment settings.
2. Open `/install/` and create the first administrator.
3. Sign in at `/login.php` and restrict access to installer endpoints.

The shipped CSS is ready to serve. To rebuild frontend assets, install Node.js and npm, then run

~~~bash
npm ci --ignore-scripts
npm run build
~~~

## Existing installations

Back up the database, configuration and uploads before upgrading. Follow [UPGRADE.md](UPGRADE.md) for schema and database-version guidance.

## Project guide

- [Changelog](CHANGELOG.md)
- [Deployment](DEPLOY.md)
- [Historical upgrade notes](docs/history/)

## Security

Keep credentials and uploads out of Git. Configure HTTPS and restrict access to private files.

## License

No license file is included. Contact the project owner for reuse terms.
