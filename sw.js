/* NextGan WiFi PWA Service Worker — Lightweight Cache-First Static + Safe Network-First Navigation */
const CACHE_VERSION = 'ngw-pwa-v10-20261130a';
const STATIC_CACHE = CACHE_VERSION + '-static';
const SHELL_CACHE = CACHE_VERSION + '-shell';
const OFFLINE_URL = '/offline.html';

const PRECACHE_CORE = [
  OFFLINE_URL,
  '/manifest.webmanifest',
  '/img/pwa/pwa-192x192.png?v=20261130a',
  '/img/pwa/pwa-512x512.png?v=20261130a',
  '/img/pwa/pwa-maskable-512x512.png?v=20261130a',
  '/img/pwa/apple-touch-icon.png?v=20261130a',
  '/img/pwa/icon.svg?v=20261130a',
  '/img/favicon.png?v=20261130a',
  '/img/ngw-brand-mark.png?v=20261125h',
  '/css/font-awesome/css/font-awesome.min.css',
  '/css/font-awesome/fonts/fontawesome-webfont.woff2?v=4.7.0',
  '/css/nextgan-responsive.css?v=20261122j',
  '/js/jquery.min.js',
  '/js/pace.min.js',
  '/js/ngw-pwa.js?v=20261130a'
];

function isCacheableStaticRequest(url) {
  if (url.origin === self.location.origin) {
    const p = url.pathname.toLowerCase();
    if (p.endsWith('/sw.js') || p === '/sw.js') return false;
    if (p.endsWith('.php')) return false;
    return (
      p === '/manifest.webmanifest' ||
      p === '/offline.html' ||
      /\.(css|js|png|jpe?g|gif|webp|svg|ico|woff2?|ttf|eot|otf|webmanifest)$/.test(p)
    );
  }
  if (
    url.hostname === 'fonts.googleapis.com' ||
    url.hostname === 'fonts.gstatic.com'
  ) {
    return true;
  }
  return false;
}

function isImmutableStaticAsset(url) {
  if (url.origin !== self.location.origin) {
    return url.hostname === 'fonts.gstatic.com';
  }
  const p = url.pathname.toLowerCase();
  if (p === '/manifest.webmanifest' || p === '/offline.html') {
    return false;
  }
  // Fonts, images, and explicitly versioned (?v=...) assets are served straight from cache without
  // generating redundant background revalidation requests to the VPS on every page navigation.
  if (url.search && /[?&]v=/.test(url.search)) {
    return true;
  }
  return /\.(png|jpe?g|gif|webp|svg|ico|woff2?|ttf|eot|otf)$/.test(p);
}

self.addEventListener('install', (event) => {
  event.waitUntil(
    (async () => {
      const shell = await caches.open(SHELL_CACHE);
      await Promise.allSettled(
        PRECACHE_CORE.map(async (assetUrl) => {
          try {
            const res = await fetch(assetUrl, { cache: 'reload' });
            if (res && res.ok) {
              await shell.put(assetUrl, res);
            }
          } catch (e) {}
        })
      );
      await self.skipWaiting();
    })()
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    (async () => {
      const keys = await caches.keys();
      await Promise.all(
        keys
          .filter((k) => k.startsWith('ngw-pwa-') && k !== STATIC_CACHE && k !== SHELL_CACHE)
          .map((k) => caches.delete(k))
      );
      if (self.registration && self.registration.navigationPreload) {
        try {
          await self.registration.navigationPreload.disable();
        } catch (e) {}
      }
      await self.clients.claim();
    })()
  );
});

self.addEventListener('message', (event) => {
  if (event.data && event.data.type === 'SKIP_WAITING') {
    self.skipWaiting();
  }
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') {
    return;
  }

  let url;
  try {
    url = new URL(req.url);
  } catch (e) {
    return;
  }

  if (url.protocol !== 'http:' && url.protocol !== 'https:') {
    return;
  }

  // Never cache authenticated PHP documents or dynamic API responses.
  // Serve directly from network; only show offline.html when a real network error occurs.
  if (req.mode === 'navigate') {
    event.respondWith(
      fetch(req).catch(async () => {
        const shell = await caches.open(SHELL_CACHE);
        const offlineRes = await shell.match(OFFLINE_URL);
        if (offlineRes) {
          return offlineRes;
        }
        return new Response(
          '<h1>NextGan WiFi Offline</h1><p>Please check your internet connection and retry.</p>',
          { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
        );
      })
    );
    return;
  }

  if (isCacheableStaticRequest(url)) {
    const immutable = isImmutableStaticAsset(url);
    event.respondWith(
      (async () => {
        const staticCache = await caches.open(STATIC_CACHE);
        const shellCache = await caches.open(SHELL_CACHE);
        const cached = (await staticCache.match(req)) || (await shellCache.match(req));

        if (cached && immutable) {
          return cached;
        }

        const networkPromise = fetch(req)
          .then((networkRes) => {
            if (networkRes && (networkRes.ok || networkRes.type === 'opaque')) {
              staticCache.put(req, networkRes.clone()).catch(() => {});
            }
            return networkRes;
          })
          .catch(() => null);

        if (cached) {
          event.waitUntil(networkPromise);
          return cached;
        }
        const net = await networkPromise;
        if (net) {
          return net;
        }
        return Response.error();
      })()
    );
  }
});
