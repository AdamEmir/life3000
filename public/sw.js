// Life3000 service worker. Caches only static assets; HTML pages and Inertia
// responses are never stored (shared-phone privacy).
const CACHE = 'life3000-v1';
const OFFLINE_URL = '/offline.html';
const STATIC_PREFIXES = ['/build/assets/', '/icons/'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.add(OFFLINE_URL)));
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) =>
                Promise.all(
                    keys
                        .filter((key) => key !== CACHE)
                        .map((key) => caches.delete(key)),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const { request } = event;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin) {
        return;
    }

    // Pages and Inertia visits: network only, offline page on failure. Never cached.
    if (request.mode === 'navigate' || request.headers.get('X-Inertia')) {
        event.respondWith(
            fetch(request).catch(
                async () =>
                    (await caches.match(OFFLINE_URL)) ?? Response.error(),
            ),
        );

        return;
    }

    // Static assets: cache first.
    if (STATIC_PREFIXES.some((prefix) => url.pathname.startsWith(prefix))) {
        event.respondWith(
            caches.match(request).then(
                (hit) =>
                    hit ??
                    fetch(request).then((response) => {
                        if (response.ok) {
                            const copy = response.clone();
                            caches
                                .open(CACHE)
                                .then((cache) => cache.put(request, copy));
                        }

                        return response;
                    }),
            ),
        );
    }
});
