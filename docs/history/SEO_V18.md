# BookMe V1.8 — SEO + technical remediation (one pass)

Stack: server-rendered PHP (no build step, no SSR/CSR split to rewrite).
Public indexable surface is: `/` (default published landing page),
`/p/<slug>`, `/page/<slug>`, `/shop`, `/shop/product/<slug>`,
`/shop/category/<slug>`. Everything else is admin, API, or a private
utility page. Rendering is server-side HTML, so title, description, H1,
content, links and schema are all present in the HTML source — no
JavaScript-rendering fix was needed.

## What was already present (verified, not re-claimed)

- Central `Seo::head()`: unique title + brand, description, single
  absolute HTTPS canonical, OG + Twitter/X tags, JSON-LD
  (WebPage/WebSite/BreadcrumbList/Product where the page actually has
  that content), Search Console / Bing verification meta only when the
  business configures a real code, GA only when a real `G-` id is set.
- Indexation gating: `Seo::indexable()` is true only in production, on a
  non-local HTTPS origin — staging/local never leaks an indexable sitemap.
- Sitemap (`/sitemap.xml`) and robots (`/robots.txt`) via
  `scripts/seo-endpoints.php`, sharing the `Seo::pages()` registry.
- Publish-time AI gate (`includes/content-policy.php`): AI-sourced pages
  cannot publish without a human review checkbox + recorded sources, and
  placeholder/duplicate AI text is rejected.
- URL canonicalization for landing/legacy/shop routes (case and trailing
  slash already 301 to the canonical path), HTTPS redirect + HSTS + CSP +
  Permissions-Policy in `config/config.php`, gzip/brotli + expiry in
  `.htaccess` and nginx, single-H1 rule in `Landing::renderPage()`,
  visible breadcrumbs on shop pages, skip links + nav/main/footer
  semantics on public pages, lazy images with dimensions via
  `Landing::image()`.

## What was broken and is fixed in V1.8

| Area | Problem | Fix |
|---|---|---|
| HTTP status / soft 404s | Shop product/category/out-of-range-page exits returned 404 status but bare text with no robots directive; legacy/public 404 pages were ad-hoc HTML | New `Seo::notFound()`: 404 + `X-Robots-Tag: noindex, nofollow` + noindex meta + Home link, used by router, `/p/`, `/page/`, home, and all four shop 404 exits |
| Canonical / faceted URLs | Shop canonical included `search` and `sort`, creating a separate canonical per filter/sort view | Canonical now strips search/sort (admin_id and page kept: identity and distinct pagination); search/sort views were already noindex and now point at the clean listing |
| Pagination duplicates | `?page=1` was a separate URL and every pagination bar linked to it | `?page=1` 301-redirects to the clean listing; page-1 pagination links are now clean |
| Sitemap / AI content | Sitemap relied solely on the publish gate; a page whose theme provenance was later edited could slip in | `Seo::pages()` now also excludes AI-sourced pages without recorded human review/sources, and deduplicates by path |
| Robots | Private POS and 2FA pages were not disallowed; static allowances were implicit | Added `Disallow: /pos/`, `/public/pos/`, `/verify-2fa.php`; added explicit `Allow: /css/ /js/ /assets/ /uploads/`; sitemap reference unchanged |
| Indexation of utilities | Booking form and POS session pages had no robots directive | Both now send `noindex, nofollow` (header + meta). Admin/API/manage were already noindex via the global header in `config.php` |
| Security headers / caching | `.htaccess` lacked HSTS, Permissions-Policy, static Cache-Control and image/JSON expiry | Added all three (HSTS HTTPS-only via `env=HTTPS`); nginx mirrored for cache + permissions (its HSTS line is documented as TLS-listener-only) |
| Image SEO / a11y | Cart item images had no alt or dimensions; landing form and chat inputs were placeholder-only | Cart images now have alt + 80x80 + lazy; form inputs and chat input have `aria-label`s; legacy page preconnects to its CDN host |
| Internal linking | (checked) Nav, footer, breadcrumbs, categories, pagination and `Seo::navigation()` all resolve; no generic-anchor rewrite was needed because anchors already use real names | No change |

## Deliberately NOT done (with reason)

- **No hreflang.** The app has no language-specific URLs; the sidebar
  language switcher is UI text only. Adding hreflang would invent
  alternate-language pages that do not exist.
- **No fake schema.** No reviews/ratings/FAQs/authors were invented;
  Product schema uses only real catalog data, and shop reviews shown are
  real approved rows.
- **No stricter CSP.** The app legitimately uses inline scripts/styles;
  the existing policy in `config.php` already covers the real sources.
- **No noindex to hide problems.** Every noindex added above is for a
  genuinely non-indexable utility/private page; broken URLs return 404.
- **No CDN migration, HTTP/3, or AVIF/WebP conversion.** Those need the
  deployment's TLS/CDN configuration and image pipeline, not app code;
  static caching + compression are in place for the deployment to serve.
- **No server-side translation.** Out of scope for SEO remediation and
  unchanged from V1.7.

## Tests

`~/workspace/tests/test_18.php`: **16/16** — notFound output, AI filter
logic (excluded/kept cases), sitemap dedupe + AI filter presence,
canonical stripping, page=1 redirect, shop notFound count, robots
content, `.htaccess`/nginx headers + compression, cart image alt/size,
form aria-labels, single-H1 rule, clean pagination page-1 link.
V1.6 suite **10/10** and V1.7 suite **17/17** still pass. Full PHP lint
clean. The pre-existing `tests/seo-policy.php` cannot run in this VM
(it fails identically on V1.7: this PHP lacks `mbstring`, and
`Pdo\Mysql` needs PHP 8.4) — that is an environment limit, not a V1.8
regression; no V1.8 code adds an `mb_*` call.

## Upgrade

Replace files, keep `config/db.php`, uploads and the database. No schema
change. On Apache the new `.htaccess` rules apply automatically; on
nginx, enable the documented HSTS line only on the TLS listener.
