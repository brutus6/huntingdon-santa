// Offline support for the app's own files ONLY. Anything else on the domain
// (WordPress pages, wp-admin, the REST API) is left alone and never cached.
// App files come from the network when online (so edits show straight away) and
// from the cache when offline. Bump VERSION after big changes.
const VERSION = "santa-202612072133";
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

// "Remind me on the night" alerts (sent by the NAS through the browser's push service)
self.addEventListener("push", (e) => {
  let d = {};
  try { d = e.data ? e.data.json() : {}; } catch (_) { d = { body: e.data && e.data.text() }; }
  e.waitUntil(self.registration.showNotification(d.title || "Huntingdon Santa 🎅", {
    body: d.body || "", icon: "/icons/icon-192.png", badge: "/icons/favicon-32.png",
    tag: d.tag || "santa", renotify: true, data: { url: d.url || "/#track" },
  }));
});
self.addEventListener("notificationclick", (e) => {
  e.notification.close();
  const url = new URL((e.notification.data && e.notification.data.url) || "/", self.location.origin).href;
  e.waitUntil(self.clients.matchAll({ type: "window", includeUncontrolled: true }).then((list) => {
    for (const c of list) if (c.url.startsWith(self.location.origin) && "focus" in c) { c.navigate(url); return c.focus(); }
    return self.clients.openWindow(url);
  }));
});
