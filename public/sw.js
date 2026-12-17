const CACHE_NAME = 'curtisstax-static-v1';

self.addEventListener('install', (event) => {
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k)))
    ).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;

  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  // Never cache HTML, authenticated /app or /admin routes, or PDFs
  if (
    req.mode === 'navigate' ||
    url.pathname.startsWith('/app/') ||
    url.pathname.startsWith('/admin/') ||
    url.pathname.endsWith('/pdf')
  ) {
    return;
  }

  // Cache static build assets and PWA icons
  if (url.pathname.startsWith('/build/assets/') || url.pathname.startsWith('/icons/')) {
    event.respondWith(
      caches.open(CACHE_NAME).then((cache) =>
        cache.match(req).then((cached) => {
          if (cached) return cached;
          return fetch(req).then((resp) => {
            if (resp && resp.status === 200) {
              cache.put(req, resp.clone());
            }
            return resp;
          });
        })
      )
    );
  }
});
