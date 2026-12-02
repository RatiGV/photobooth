// Keeps the booth page and its assets available offline (network first, cache fallback).
const CACHE = 'pb-booth-v1';
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));
self.addEventListener('fetch', e => {
  const req = e.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  const p = url.pathname;
  const cacheable = p.endsWith('/booth.php') || p.includes('/assets/') || p.includes('/uploads/');
  if (!cacheable) return;
  e.respondWith(
    fetch(req).then(res => {
      if (res.ok) { const copy = res.clone(); caches.open(CACHE).then(c => c.put(req, copy)); }
      return res;
    }).catch(() => caches.match(req, { ignoreSearch: !p.endsWith('/booth.php') }).then(r => r || Response.error()))
  );
});
