const DEPLOY_VERSION = new URL(self.location.href).searchParams.get('build') || 'dev';
const CACHE_VERSION = `nexgestion-pwa-v3-${DEPLOY_VERSION}`;
const STATIC_CACHE = `${CACHE_VERSION}-static`;
const ASSET_PATH = new URL('assets/', self.registration.scope).pathname;

const STATIC_ASSETS = [
  'offline.html',
  `assets/css/compiled.css?build=${encodeURIComponent(DEPLOY_VERSION)}`,
  `assets/logo.png?build=${encodeURIComponent(DEPLOY_VERSION)}`,
  `assets/favicon.ico?build=${encodeURIComponent(DEPLOY_VERSION)}`,
  `assets/js/pwa-register.js?build=${encodeURIComponent(DEPLOY_VERSION)}`
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(STATIC_CACHE).then((cache) => cache.addAll(STATIC_ASSETS)).then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) => Promise.all(
      keys.filter((k) => k.startsWith('nexgestion-pwa-') && !k.startsWith(CACHE_VERSION)).map((k) => caches.delete(k))
    )).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  const url = new URL(req.url);

  if (req.method !== 'GET') {
    return;
  }

  // Nunca interceptar esquemas no HTTP(S) (p.ej. chrome-extension://).
  if (url.protocol !== 'http:' && url.protocol !== 'https:') {
    return;
  }

  // Solo gestionamos caché para mismo origen.
  if (url.origin !== self.location.origin) {
    return;
  }

  const pathname = url.pathname || '';

  if (req.mode === 'navigate') {
    event.respondWith(
      fetch(req)
        .catch(() => caches.match('offline.html'))
    );
    return;
  }

  // Las respuestas PHP y cualquier recurso fuera de /assets son dinámicos.
  // El navegador conserva sus cabeceras HTTP; el SW no almacena una copia.
  if (pathname.endsWith('.php') || !pathname.startsWith(ASSET_PATH)) {
    return;
  }

  event.respondWith(
    caches.match(req).then((cached) => {
      if (cached) {
        return cached;
      }
      return fetch(req).then((res) => {
        if (res && res.ok) {
          const copy = res.clone();
          caches.open(STATIC_CACHE).then((cache) => cache.put(req, copy)).catch(() => {});
        }
        return res;
      });
    })
  );
});

self.addEventListener('push', (event) => {
  let payload = {};
  try {
    payload = event.data ? event.data.json() : {};
  } catch (e) {
    payload = {};
  }

  const title = payload.title || 'Notificación CRM';
  const options = {
    body: payload.body || '',
    tag: payload.tag || undefined,
    data: {
      href: payload.href || 'router.php?view=dashboard'
    }
  };

  event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const href = (event.notification && event.notification.data && event.notification.data.href)
    ? event.notification.data.href
    : 'router.php?view=dashboard';
  event.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windowClients) => {
      for (const client of windowClients) {
        if ('focus' in client) {
          client.focus();
          if ('navigate' in client) {
            return client.navigate(href);
          }
          return;
        }
      }
      if (clients.openWindow) {
        return clients.openWindow(href);
      }
    })
  );
});
