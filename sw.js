// Offline support for the app's own files ONLY. Anything else on the domain
// (WordPress pages, wp-admin, the REST API) is left alone and never cached.
// App files come from the network when online (so edits show straight away) and
// from the cache when offline. Bump VERSION after big changes.
const VERSION = "santa-202611271823";
const FILES = ["./", "index.html", "privacy/", "style.css", "app.js", "data.js", "areas.js", "manifest.webmanifest",
  "icons/favicon-32.png", "icons/logo-420.webp", "icons/logo-420.jpg", "icons/santa-192.png", "icons/apple-touch-icon.png", "icons/icon-192.png", "icons/icon-512.png"];
const APP_PATHS = new Set(FILES.map((f) => new URL(f, self.registration.scope).pathname));
self.addEventListener("install", (e) => e.waitUntil(caches.open(VERSION).then((c) => c.addAll(FILES)).then(() => self.skipWaiting())));
self.addEventListener("activate", (e) => e.waitUntil(caches.keys()
  .then((ks) => Promise.all(ks.filter((k) => k !== VERSION).map((k) => caches.delete(k)))).then(() => self.clients.claim())));
self.addEventListener("fetch", (e) => {
  const url = new URL(e.request.url);
  if (e.request.method !== "GET" || url.origin !== location.origin || !APP_PATHS.has(url.pathname)) return;
  e.respondWith(fetch(e.request).then((res) => {
    if (res.ok) { const copy = res.clone(); caches.open(VERSION).then((c) => c.put(url.pathname, copy)); }
    return res;
  }).catch(() => caches.match(url.pathname)));
});
