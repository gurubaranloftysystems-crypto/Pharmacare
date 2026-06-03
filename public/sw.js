// public/sw.js
// PharmaCare Service Worker
//
// BUMP THIS VERSION ON EVERY DEPLOY — controls cache invalidation.
// Format: pharmacare-v{MAJOR}.{MINOR}.{PATCH}
const SW_VERSION   = 'pharmacare-v1.0.0';

const CACHE_SHELL  = SW_VERSION + '-shell';   // App shell (static assets)
const CACHE_PAGES  = SW_VERSION + '-pages';   // HTML pages (cache-then-network)

// ---------------------------------------------------------------------------
// Shell files — cached on install, served from cache first always.
// Add every static asset the app needs to work offline.
// NEVER add API endpoints here.
// ---------------------------------------------------------------------------
const SHELL_FILES = [
  // Vendor
  '/pharmacy/assets/vendor/bootstrap/css/bootstrap.min.css',
  '/pharmacy/assets/vendor/bootstrap/js/bootstrap.bundle.min.js',
  '/pharmacy/assets/vendor/jquery/jquery-3.7.1.min.js',

  // App
  '/pharmacy/assets/css/pharmacy.css',
  '/pharmacy/assets/js/app.js',

  // Icons
  '/pharmacy/assets/icons/icon-192x192.png',
  '/pharmacy/assets/icons/icon-512x512.png',

  // Error fallback page (served when network + cache both fail)
  '/pharmacy/offline.html',
];

// ---------------------------------------------------------------------------
// URL pattern matchers
// ---------------------------------------------------------------------------

/** Internal API calls that must go network-first */
const isApiCall = (url) =>
  url.pathname.includes('/api/v1/') ||
  url.pathname.includes('/pharmacy/api/');

/** Static assets that live in /assets/ — always cache-first */
const isStaticAsset = (url) =>
  url.pathname.startsWith('/pharmacy/assets/') ||
  url.pathname.match(/\.(css|js|png|jpg|jpeg|webp|svg|ico|woff2?|ttf)$/);

/** PharmaCare page request (HTML — cache-then-network) */
const isPageRequest = (req, url) =>
  req.mode === 'navigate' ||
  (req.method === 'GET' && req.headers.get('accept')?.includes('text/html') &&
   url.pathname.startsWith('/pharmacy/'));

// ===========================================================================
// INSTALL — pre-cache shell files
// ===========================================================================
self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_SHELL)
      .then((cache) => cache.addAll(SHELL_FILES))
      .then(() => {
        console.log('[SW] Shell cached:', SW_VERSION);
        return self.skipWaiting(); // activate immediately — no waiting tab required
      })
      .catch((err) => console.error('[SW] Shell cache failed:', err))
  );
});

// ===========================================================================
// ACTIVATE — delete old caches, claim clients
// ===========================================================================
self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(
        keys
          .filter((key) => key !== CACHE_SHELL && key !== CACHE_PAGES)
          .map((key) => {
            console.log('[SW] Deleting old cache:', key);
            return caches.delete(key);
          })
      )
    ).then(() => {
      console.log('[SW] Activated:', SW_VERSION);
      return self.clients.claim(); // take control of all open tabs immediately
    })
  );
});

// ===========================================================================
// FETCH — strategy dispatch
// ===========================================================================
self.addEventListener('fetch', (event) => {
  // Only handle GET + POST; skip non-http(s) schemes
  const url = new URL(event.request.url);
  if (!['http:', 'https:'].includes(url.protocol)) return;

  // ------------------------------------------------------------------
  // 1. API calls → Network-first, fallback to queued response
  // ------------------------------------------------------------------
  if (isApiCall(url)) {
    event.respondWith(networkFirstApi(event.request));
    return;
  }

  // ------------------------------------------------------------------
  // 2. Static assets → Cache-first, fallback to network
  // ------------------------------------------------------------------
  if (isStaticAsset(url)) {
    event.respondWith(cacheFirstStatic(event.request));
    return;
  }

  // ------------------------------------------------------------------
  // 3. Page navigation → Network-first, fallback to cache, then offline.html
  // ------------------------------------------------------------------
  if (isPageRequest(event.request, url)) {
    event.respondWith(networkFirstPage(event.request));
    return;
  }

  // Default: pass through
});

// ===========================================================================
// STRATEGY: Network-first for API
// On network failure → return offline JSON so UI can queue locally.
// ===========================================================================
async function networkFirstApi(request) {
  try {
    const response = await fetch(request.clone());
    return response;
  } catch {
    // Network unavailable — return a structured offline response so
    // SyncEngine.queue() can handle it in JS.
    return new Response(
      JSON.stringify({
        success: false,
        offline: true,
        message: 'You are offline. Request queued for sync.',
      }),
      {
        status: 503,
        headers: {
          'Content-Type': 'application/json',
          'X-PharmaCare-Offline': '1',
        },
      }
    );
  }
}

// ===========================================================================
// STRATEGY: Cache-first for static assets
// Serve from CACHE_SHELL. If miss, fetch and store in CACHE_PAGES.
// ===========================================================================
async function cacheFirstStatic(request) {
  const cached = await caches.match(request, { cacheName: CACHE_SHELL });
  if (cached) return cached;

  try {
    const response = await fetch(request.clone());
    if (response.ok) {
      const cache = await caches.open(CACHE_PAGES);
      cache.put(request, response.clone());
    }
    return response;
  } catch {
    // Asset missing from cache and no network — nothing to serve
    return new Response('Asset unavailable offline', { status: 503 });
  }
}

// ===========================================================================
// STRATEGY: Network-first for page navigation
// Try network → update CACHE_PAGES. On fail → serve cached page → offline.html
// ===========================================================================
async function networkFirstPage(request) {
  try {
    const response = await fetch(request.clone());
    if (response.ok) {
      const cache = await caches.open(CACHE_PAGES);
      cache.put(request, response.clone());
    }
    return response;
  } catch {
    const cached = await caches.match(request);
    if (cached) return cached;

    // Last resort: serve the offline fallback page
    const offline = await caches.match('/pharmacy/offline.html');
    return offline || new Response('<h1>PharmaCare is offline</h1>', {
      status: 503,
      headers: { 'Content-Type': 'text/html' },
    });
  }
}

// ===========================================================================
// BACKGROUND SYNC — flush SyncEngine queue when connectivity is restored
// Tag names must match SyncEngine.queue() in app.js
// ===========================================================================
self.addEventListener('sync', (event) => {
  console.log('[SW] Background sync fired:', event.tag);

  if (event.tag === 'pharmacare-sync-bills') {
    event.waitUntil(notifyClientsSync('bills'));
  }

  if (event.tag === 'pharmacare-sync-adjustments') {
    event.waitUntil(notifyClientsSync('adjustments'));
  }

  if (event.tag === 'pharmacare-sync-audit') {
    event.waitUntil(notifyClientsSync('audit'));
  }
});

/**
 * Tell all open PharmaCare tabs to run SyncEngine.flush() for the given type.
 * The service worker cannot call SyncEngine directly — it lives in the page JS.
 */
async function notifyClientsSync(type) {
  const clients = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
  clients.forEach((client) => {
    client.postMessage({ type: 'SW_SYNC_TRIGGER', syncType: type });
  });
}

// ===========================================================================
// MESSAGE HANDLER — receive commands from app.js
// ===========================================================================
self.addEventListener('message', (event) => {
  if (!event.data) return;

  switch (event.data.type) {

    // app.js calls this to confirm SW version for UI display
    case 'GET_VERSION':
      event.source.postMessage({ type: 'SW_VERSION', version: SW_VERSION });
      break;

    // app.js calls this after a successful online sync flush
    case 'SYNC_COMPLETE':
      console.log('[SW] Sync complete reported by client:', event.data.syncType);
      break;

    // Force cache clear + reload (used on deploy)
    case 'SKIP_WAITING':
      self.skipWaiting();
      break;
  }
});

// ===========================================================================
// PUSH NOTIFICATIONS — placeholder for future low-stock / expiry alerts
// ===========================================================================
self.addEventListener('push', (event) => {
  if (!event.data) return;

  let payload = { title: 'PharmaCare', body: 'Notification', icon: '/pharmacy/assets/icons/icon-192x192.png' };

  try {
    payload = { ...payload, ...event.data.json() };
  } catch {
    payload.body = event.data.text();
  }

  event.waitUntil(
    self.registration.showNotification(payload.title, {
      body:    payload.body,
      icon:    payload.icon || '/pharmacy/assets/icons/icon-192x192.png',
      badge:   '/pharmacy/assets/icons/icon-192x192.png',
      tag:     payload.tag || 'pharmacare-notification',
      data:    payload.data || {},
    })
  );
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  event.waitUntil(
    self.clients.matchAll({ type: 'window' }).then((clients) => {
      if (clients.length) {
        clients[0].focus();
      } else {
        self.clients.openWindow(event.notification.data?.url || '/');
      }
    })
  );
});
