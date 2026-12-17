# BookMe V1.5 — System-wide modern UI

## What changed, and how it reaches every screen
Instead of editing every view, V1.5 adds one layer in the place that
already decorates every server-rendered page: `appearance_document()`
in `includes/appearance.php` (output-buffered from `config/config.php`).
It now injects `css/bookme-ui.css` and `js/bookme-ui.js` into every
HTML document — admin, POS, login, 2FA, public homepage and every
other rendered page — exactly once (idempotency verified by the
existing appearance-policy test, which still passes 7/7).

No original stylesheet or view logic was edited. If the UI files fail
to load, the app looks and works exactly like V1.4.

## The new look
- **Sidebar:** navigation icons sit in soft rounded chips that tilt
  on hover; the active item's chip becomes a gradient with a glow.
  Links slide right on hover. A collapse toggle (topbar, ☰) shrinks
  the sidebar to icons only on desktop and remembers the choice
  per browser.
- **Topbar:** glass blur, soft shadow, gradient page title, and a
  "Jump to… ⌘K" button that opens the existing command palette.
- **Cards everywhere:** admin cards get a deeper soft shadow, a
  20px radius, and a gentle lift on hover. The dashboard hero gets
  a soft glow corner; stat cards lift too.
- **Buttons:** primary/indigo/purple/green/red families get matching
  gradients with shadows and a press scale (.97) — in admin, login
  and public pages alike.
- **Inputs:** larger radius, hover border, focus lift + glow.
- **Tables:** JS wraps admin tables in a rounded, shadowed,
  horizontally scrollable container, so wide tables no longer break
  cards. Rows already glowed on hover from the base theme.
- **Page motion:** main content rises in with a gentle stagger
  (5 steps). Reduced-motion users and `body.bookme-motion-off`
  get no animation at all.
- **New reusable components** (views can adopt them; dashboard
  already does): `.bmu-card`, `.bmu-card--gradient`, `.bmu-btn`
  (+ `--primary` / `--ghost`), `.bmu-badge` (+ green/amber/red),
  `.bmu-section-title`, `.bmu-empty`, `.bmu-progress`,
  `.bmu-shimmer`, `.bmu-table-wrap`.
- **Dashboard:** quick-action chips in the hero (Bookings, POS,
  Business 360, Growth Hub) — additive HTML only, no logic change.
- **Login:** gradient top bar on the login card.

## Dark mode, mobile, print — not broken
All colours come from the existing `--ui-*` tokens, so light/dark/
system themes keep working (gradient text adapts in dark mode).
Mobile keeps the overlay sidebar; cards shrink to 16px radius.
Print strips shadows and transforms, as before.

## Honest limits
- This is a design layer, not a rewrite: views that render their
  own inline styles or custom landing-page blocks keep their own
  look (those blocks are per-page designs, not app chrome).
- The sidebar collapse and Jump button need JavaScript; without
  it, the sidebar and palette still work the old way (Menu button
  on mobile, Ctrl/Cmd+K for the palette).
