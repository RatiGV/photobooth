// Keeps the booth page and its assets available offline (network first, cache fallback).
const CACHE = 'pb-booth-v37';
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));
self.addEventListener('fetch', e => {
  const req = e.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  const p = url.pathname;
  const isBooth = p.endsWith('/booth.php') || p.includes('/booth/');
  const cacheable = isBooth || p.includes('/assets/') || p.includes('/uploads/');
  if (!cacheable) return;
  e.respondWith(
    fetch(req).then(res => {
      if (res.ok) { const copy = res.clone(); caches.open(CACHE).then(c => c.put(req, copy)); }
      return res;
    }).catch(() => caches.match(req, { ignoreSearch: !isBooth }).then(r => r || Response.error()))
  );
});
