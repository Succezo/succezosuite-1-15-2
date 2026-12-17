# Business branding and storefront remediation

Implemented 2026-10-21. This is a scoped enhancement, not certification that every application module is production-ready.

## Configure and review

- Open `/admin.php?view=settings`. Business administrators can save their business identity and brand color, upload a logo, browser icon and social sharing image, set a shop heading/introduction, tagline and footer, and configure default public SEO titles/descriptions and search visibility.
- Open `/admin.php?view=shop&tab=settings` to save the currency for newly created products, tax rate and flat shipping cost. These settings are persisted in the database for that business, including across browsers.
- Use the shop's **View Store** link, or `/shop?admin_id=YOUR_ADMIN_ID`, to review a business catalog. `/shop` uses the default published landing page's business when one exists. Product and category pages resolve their own content owner.
- Existing product prices and currencies are preserved when the default currency changes. Cart checkout accepts one business and currency at a time.

## Functional changes

The shop administration view now renders its buffered content once. Shop settings previously lived only in localStorage and were disconnected from checkout. The real settings endpoint validates tax, shipping and currency and requires existing account authorization and CSRF protection.

Public shop search submits a normal URL with business context, works without JavaScript, and clears correctly. Sorting, pagination, category links and empty results are server-rendered. Product buttons respect stock availability. The shop layout adapts to mobile and existing light/dark preferences.

Cart quantity overflow now reports an error instead of silently leaving the quantity unchanged. The cart quote supplies actual product currency, tax, shipping and final total. Checkout displays that quote and retains the final order number and total after submission. Physical products require a shipping address and city. Order writes retain their database transaction and stock checks. Cash on delivery is the supported checkout method; unconnected online-payment options are no longer offered or accepted as completed checkout integrations. Repeated clicks are disabled during submission; durable request replay after an ambiguous network outcome is not implemented.

Brand uploads reuse the media library's MIME/extension checks, SVG validation, dimensions, owner scoping, private filesystem storage and public image delivery. Each branding file has a 2 MB limit. Failed settings saves compensate for newly uploaded images. Removing or replacing a brand image detaches it from the brand; previously saved media remains in Media for deliberate removal.

## SEO and ownership

The authenticated workspace uses its own business logo and color. Public landing, legacy content and product pages use their content owner's identity, independent of the visitor's login. Shop, landing and content metadata share the configured business defaults; explicit page/product metadata takes priority. A social image falls back to the business logo. The browser icon is shared across documents that resolve that business.

Search visibility can hide a business's public content and excludes those URLs from the shared discovery registry. Local/test origins always remain noindex. Canonical origins, domain verification and analytics deployment configuration remain trusted environment settings; entering a website URL in Business settings does not change the application's canonical origin. Authenticated, token and transactional routes retain their private indexing rules.

Settings and media use the existing schema. No new schema migration is required. Payment providers, shipment-zone calculations, full shop/POS inventory unification, and the broader remediation backlog remain separate work documented in `PRODUCTION_REMEDIATION.md`.

## Regression checks

`tests/branding-shop-browser.cjs` creates two disposable business accounts and published landing pages, runs actual settings uploads and shop/checkout browser journeys, checks business isolation and public metadata, rejects unsafe SVGs, tests logo removal and search visibility, and cleans up its accounts, orders, stock movements and media. It is included in the local quality gate and GitHub verification workflow. Screenshot output is optional through `BOOKME_BRAND_ARTIFACTS`.

Final disposable-sandbox verification passed **55/55 quality-gate commands in 281.0 seconds**, including syntax checks for **249 PHP files**, **26 branding/landing/shop/checkout browser checks**, and the existing authentication, authorization, tenant isolation, billing, POS, media, OAuth, content, SEO and observability suites. The branded storefront passed the automated accessibility scan and a 390-pixel mobile overflow check. Hosted GitHub CI was updated but was not run in this local session.

Final logs:
- `C:\Users\premk\.cache\bookme-validation\sandbox_7881c2ade23f\artifacts\branding-verified.stdout.log`
- `C:\Users\premk\.cache\bookme-validation\sandbox_7881c2ade23f\artifacts\branding-verified.stderr.log`

The first integrated attempt exposed a stateless sitemap dependency on page helpers. The discovery registry now reads the visibility policy directly from the database; production sitemap parity and robots tests passed after correction. An interrupted attempt also stopped the sandbox services; those services were restored before the final complete run. Earlier failed/interrupted logs were retained.

Local mobile laboratory measurements (4x CPU throttling): `/` LCP 744 ms; `/p/seo-about` 456 ms; `/shop` 476 ms; product page 488 ms. CLS was 0 for all four. These are local lab measurements, not production field metrics or shared-hosting capacity certification.

Light, dark and mobile previews are in `artifacts/branding/` under the sandbox directory. They depict a disposable sample business created and removed by the test. User business settings were not replaced with the sample brand.

The sandbox remains at `http://127.0.0.1:8096/`, with database port 13361. Use the existing sandbox account to review Settings and Shop. The existing production-readiness limitations in `PRODUCTION_REMEDIATION.md` remain in effect.
