/* BookMe v4 service worker — caches ONLY static assets (CSS/JS/icons).
   Pages, bookings, carts and API responses are never cached, so a booking
   or payment can never be served stale. Bump CACHE when assets change. */
const CACHE = 'bookme-v4-1';
const ASSETS = [
  '/css/bookme-3d.css', '/css/bookme-v4.css',
  '/js/bookme-3d.js', '/js/bookme-v4.js',
  '/assets/img/succezosuite-icon-192.png', '/assets/img/succezosuite-icon-512.png'
];
self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(ASSETS)).then(() => self.skipWaiting()));
});
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener('fetch', (e) => {
  const url = new URL(e.request.url);
  const isStatic = ASSETS.some((a) => url.pathname === a);
  if (e.request.method !== 'GET' || !isStatic) return; // network only for everything else
  e.respondWith(caches.match(e.request).then((hit) => hit || fetch(e.request).then((res) => {
    const copy = res.clone();
    caches.open(CACHE).then((c) => c.put(e.request, copy));
    return res;
  })));
});
