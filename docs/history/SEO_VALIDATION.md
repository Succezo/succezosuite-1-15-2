# SEO and technical validation — 19 October 2026

Implemented directly in the existing PHP application. Local HTTP is supported deliberately. Public indexation requires `APP_ENV=production` and an explicitly configured, public HTTPS `APP_URL`. Placeholder domains are ignored; local/staging pages carry noindex, local robots disallows crawling, and the local sitemap is empty. No live database or existing `.env` was changed.

The application was exercised on PHP **8.5.11** and native MySQL **26.7.0**, using a fresh disposable database. All **203 PHP files** passed syntax checks. These are the available Windows versions checked against the [PHP release announcement](https://www.php.net/releases/8_5_11.php) and [MySQL downloads](https://dev.mysql.com/downloads/mysql/). Oracle also documents a [26.7.1 Docker-only security update](https://dev.mysql.com/doc/relnotes/mysql/26.7/en/news-26-7-1.html); the public `library/mysql:26.7.1` tag returned 404 when checked. The existing community container target was retained rather than selecting an unavailable image.

## Changes

- Shared metadata, canonical URLs, robots directives, Open Graph, Twitter cards, WebPage/WebSite/Product/Breadcrumb JSON-LD, and a published-content discovery registry.
- `/robots.txt` and `/sitemap.xml`; draft/deleted pages are excluded, legacy landing URLs redirect, and the selected homepage has one canonical URL.
- Clean `/page/{slug}`, `/shop`, `/shop/product/{slug}`, and `/shop/category/{slug}` routes. Published catalog content, categories and pagination render in HTML without JavaScript. Search, sort, cart, checkout, previews and tenant filters have deliberate crawl policies.
- Local compiled Tailwind CSS, self-hosted icon fonts and licenses, responsive navigation, skip links, labels, focus states, contrast fixes, and corrected admin document nesting.
- Local image dimensions, lazy/eager priorities, an original-preserving WebP/AVIF variant tool, and picture/srcset support. Existing external image content is not downloaded or invented.
- Fixed shop schema/query mismatches, string product/order IDs, anonymous session carts, cart ownership, CSRF, transactional order creation and server-controlled totals. New installs include compatibility fields; existing databases have an explicit additive CLI migration.
- Trusted proxy IP configuration, optional HTTPS/HSTS enforcement, private no-store session HTML, static cache/compression configuration, generic outages and bounded status/error logging.
- Optional consent-gated GA4, Google/Bing verification configuration, and optional Web Vitals/JavaScript-error collection without query strings, stack traces or customer data.
- AI-assisted content provenance, human review/source checks before publication, empty/placeholder/exact-duplicate safeguards, and removal of invented testimonial defaults from theme templates. These checks do not establish the factual accuracy of an owner's claims.
- Automated integration, browser, accessibility, discovery, image and performance tests; a GitHub Actions workflow is supplied but was not executed on GitHub.

## Validation matrix

PASS means the stated scope was freshly demonstrated. FAIL in deployment rows means the production requirement has not been demonstrated; it does not mean local HTTP should be disabled.

| Area | Result | Evidence / boundary |
|---|---|---|
| Noindex | PASS | Local/public-private HTTP checks; production indexation and proxy policy unit checks |
| Broken links | PASS | Internal HTTP links on all 9 published fixture routes; default homepage inspected separately |
| Meta titles | PASS | Exactly one nonempty, unique title across the 9 fixture routes |
| Meta descriptions | PASS | Exactly one nonempty, unique description across the fixture routes |
| H1 hierarchy | PASS | One H1 per tested route; landing heading normalization; default homepage checked |
| Canonicals | PASS | One self canonical per route; HTTPS origin generation tested using a reserved example domain |
| Sitemap | PASS | Production-policy XML parsed; 9 unique published HTTPS URLs match actual 200 routes; local sitemap excludes noindex URLs |
| Robots | PASS | Production-policy allow/disallow and sitemap reference; local disallow; rendering assets remain crawlable in production |
| URL architecture | PASS | Clean page/product/category routes, pagination and missing-resource checks |
| Redirects | PASS | Legacy landing and mixed-case/trailing-slash aliases reach the final 200 URL in one hop |
| HTTP status | PASS | Valid routes 200; aliases 301; draft/missing resources 404; simulated DB outage 503 with Retry-After |
| Structured data | PASS | JSON parsed on all fixture routes; data-backed entity types only; external rich-result eligibility not certified |
| Open Graph | PASS | Single title/description/url/type/site_name set; image tags only when an actual image is supplied |
| Twitter/X | PASS | Card/title/description checks; image conditional on actual supplied media |
| Image SEO | PASS | GD-generated WebP/AVIF variants, real dimensions, srcset, and eager priority markup tested; business image descriptions still depend on supplied content |
| LCP | PASS (local lab) | Four 390px Edge samples with 4x CPU slowdown passed 2.5s; no network throttling; not field p75 |
| INP | FAIL (field unmeasured) | Collection module tested; real interaction distribution needs deployed traffic |
| CLS | PASS (local lab) | 0 in the four recorded lab samples; real traffic/content can differ |
| TTFB | PASS (local) | Per-route timings recorded in `tests/performance-results.json`; no production latency claim |
| Mobile | PASS | 320/360/375/390/412/768/1440px overflow checks; fallback homepage also tested |
| Accessibility | PASS (tested pages) | Axe WCAG A/AA checks: no violations on fixture routes and fallback homepage; not a manual screen-reader certification |
| HTTPS | FAIL (deployment pending) | Local HTTP retained as requested; enforcement and trusted proxy policy implemented; no public domain/certificate supplied |
| Security headers | PASS (local) | Application CSP/nosniff/referrer/permissions and private caching present; actual TLS/HSTS deployment unverified |
| Caching | PASS (application policy) | Private no-store HTML and stateless discovery policy; Apache/Nginx static rules configured; CDN behavior requires deployment validation |
| Compression | FAIL (server runtime unverified) | Apache Brotli when available/gzip fallback and Nginx gzip configured; PHP development server does not exercise these modules |
| Analytics | FAIL (credentials pending) | No invented measurement/verification IDs; consent-gated integration supplied, real delivery not verified |
| Error monitoring | PASS (application scope) | Metric/error beacons, CSRF/private-path rejection and bounded server logs tested; reverse-proxy 502s need host monitoring |
| AI content safeguards | PASS (policy checks) | Unreviewed AI rejected, reviewed sourced input accepted, empty publication rejected; review remains a human responsibility |
| Regression tests | PASS | 63 HTTP checks, domain transactions, browser login/calendar/editor, catalog CRUD, anonymous checkout and SEO suites |
| Production build | PASS (assets/config) | `npm run build`, PHP lint and `docker compose config --quiet`; actual container startup is unverified |

## Reproduce

Use a disposable database, never an installed business database, for these fixture and mutation tests. Set `DB_*`, `BOOKME_TEST_DATABASE` to the same disposable DB name, `BOOKME_TEST_URL`, `BOOKME_TEST_EMAIL`, `BOOKME_TEST_PASSWORD`, `BOOKME_PHP_BINARY`, and `BOOKME_BROWSER_CHANNEL` (`msedge` on this Windows validation host). `BOOKME_RUM_TEST_URL` must point to an instance started with `RUM_ENABLED=true` for the observability test.

```text
npm ci --ignore-scripts
npm run build
php scripts/check.php
python tests/smoke.py
php tests/domain.php
node tests/browser.cjs
php tests/seo-fixtures.php
php tests/content-policy.php
php tests/seo-policy.php
php tests/images.php
python tests/discovery.py
node tests/seo.cjs
node tests/default-home.cjs
python tests/shop.py
node tests/observability.cjs
node tests/performance.cjs
docker compose config --quiet
```

JSON test results are generated locally and ignored by Git. Tests use synthetic business records in the disposable database; they do not audit the owner's actual published content or payment-provider account.

## Local use and deployment boundary

Existing installation: back up the configured database, then run `php scripts/upgrade-shop.php` against that database to add missing catalog fields. This command never drops tables or data. It was validated on the disposable database; it was not run against the owner's configured database. New installations already receive these fields.

Run PHP 8.5 locally with `php -S 127.0.0.1:8080 router.php` after configuring a working MySQL database. Leave `APP_URL` empty for request-derived local URLs, or use the actual local origin. Keep `FORCE_HTTPS=false` locally.

For deployment, set the real `APP_URL=https://...`, configure a certificate/reverse proxy, then enable `FORCE_HTTPS=true` and list only actual proxy IPs in `TRUSTED_PROXIES`. Configure Google/Bing verification and GA4 only with the owner's real IDs. `RUM_ENABLED=true` enables bounded daily JSONL logs under `logs/`; retention/shipping belongs to the host's log policy. Never cache session HTML/API responses publicly at a CDN. Static assets have a seven-day cache configuration; rebuild/version assets when changing a release.

Apache/Nginx configuration, Brotli availability, HTTP/2 or HTTP/3, CDN rules, TLS, external payment/email/WhatsApp integrations, Search Console submission, real analytics delivery and field Core Web Vitals need the actual hosting environment/accounts. Docker Desktop's Linux engine was unavailable on this machine, so no container image/startup result is claimed. No external deployment, DNS change, account connection or paid service was performed. There are no localized public routes requiring hreflang, and no article/author/location data was fabricated for schema.
