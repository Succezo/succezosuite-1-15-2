# BookMe V1.13 — Modern, elegant, responsive UI

A design layer only. Nothing about how the app works changed — only how
it looks and behaves on different screens. If `css/bookme-modern.css` or
`js/bookme-modern.js` fail to load, the app looks like V1.12 and works
identically.

## Design system (css/bookme-modern.css)

- Tokens: `--m-radius` (16px), soft two-layer shadows, focus ring,
  system font stack, `--m-text/--m-muted/--m-line/--m-surface` colours
  that fall back to the existing `--ui-*` theme tokens, so light, dark,
  and system themes keep working.
- Fluid type: headings use `clamp()` — 1.4rem on phones rising to 1.9rem
  on desktop, with tight letter-spacing for a professional feel.
- Cards: every `.bmu-card`, `.bm3d`, and rounded white panel gets the
  same radius, border, and soft shadow — the app stops looking like a
  collection of different eras.
- Touch: 44px minimum touch targets on phones; inputs get a visible
  focus ring (keyboard users can always see where they are).
- Topbar: sticky with a backdrop blur (glass effect) so it stays usable
  on long pages without covering content harshly.

## Responsive behaviour (all screens)

| Screen | Behaviour |
|---|---|
| Phones <640px | Single-column grids, stacked forms, full-width inputs, card-row tables with column labels, compact topbar, Jump button hidden, drawer navigation |
| Tablets 640-1023px | Two-column where sensible, horizontally scrolling tables, drawer navigation below 768px, full sidebar at 768px+ |
| Desktop >=1024px | Full sidebar (collapsible to icons-only, persisted), generous 1.5-2rem main padding |
| Wide >=1440px | Content centred at a 1440px max-width so lines never stretch edge to edge |

## Mobile navigation (the one real fix)

Before: the mobile Menu button toggled a `hidden` class on an element
that also carried `flex`, so the sidebar appeared in normal flow —
cramped, with no backdrop and no way to close it except tapping Menu
again. Now: a proper off-canvas drawer (`js/bookme-modern.js`) with a
backdrop, closing on link click, Escape, backdrop tap, or resize to
desktop. The desktop collapse toggle is untouched.

## Flow & function audit (whole app, this release)

- 42/42 allowed admin views resolve to files; 0 nav items outside the
  allowed list.
- All `fetch()`/API targets in views and JS resolve; `/api/settings`
  was flagged by the first scan and then verified as routed by
  `router.php` to `api/all-api.php` — not a missing endpoint.
- Viewport meta present on every entry page (admin via layout, shop via
  storefront template, POS via layout, portal, login, 2FA, public pages).
- No admin-view form lacks a submit button.
- Full suites pass (below), so the redesign broke no flow.

## Accessibility & polish

- `prefers-reduced-motion` disables transitions/animations.
- Dark theme via `prefers-color-scheme` with softened shadows.
- Print stylesheet hides navigation/topbar and strips shadows.
- First invalid form field receives focus on submit (keyboard users).

## Tests

`~/workspace/tests/test_23.php`: **23/23** — injection exactly once,
non-documents/fragments unchanged, CSS braces balanced, all
breakpoints, fluid type, reduced-motion, dark, print, drawer, card-row
tables, drawer button replacement, viewport + desktop toggle kept,
42-view audit, operations views, portal viewport.
Plus: `node --check` on every JS file, full PHP lint, and regressions
test_22 **17/17**, test_21 **33/33**, test_20 **30/30**, test_19
**20/20**, test_18 **16/16**, test_17 **17/17**, test_16 **10/10**.
Not run here: live rendering on a real phone/tablet/desktop and a
real-MySQL run (standing limits) — please eyeball the zip on your
devices; the layer is designed to degrade gracefully if anything fails.
