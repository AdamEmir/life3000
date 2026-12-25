// Life3000 service worker. Caches only static assets; HTML pages and Inertia
// responses are never stored (shared-phone privacy).
const CACHE = 'life3000-v1';
const OFFLINE_URL = '/offline.html';
// Never add /weight/photos (or any user upload) here: progress photos must never be cached.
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

// Push reminders. The payload is a WebPushMessage as JSON (title, body, icon, badge, tag, renotify, lang and the
// link in data.url); a bad or empty one still shows a plain Life3000 notification, because a push that shows
// nothing is penalised by the browser.
const DEFAULT_URL = '/dashboard';

/**
 * A same-origin path only ("/vehicles/5"); anything else opens the dashboard. The link is resolved first and its
 * origin compared, because the URL parser reads a backslash as "/" and drops tabs and newlines: "/\evil.com" and
 * "/<tab>/evil.com" both start with one slash yet lead to another host.
 */
function safePath(url) {
    try {
        const resolved = new URL(url, self.location.origin);

        if (
            typeof url === 'string' &&
            url.startsWith('/') &&
            resolved.origin === self.location.origin &&
            // "/..//evil.com" resolves to "//evil.com", which a later resolve would read as another host.
            !resolved.pathname.startsWith('//')
        ) {
            return resolved.pathname + resolved.search + resolved.hash;
        }
    } catch {
        // Not a URL at all.
    }

    return DEFAULT_URL;
}

self.addEventListener('push', (event) => {
    let payload = {};

    try {
        payload = (event.data && event.data.json()) || {};
    } catch {
        payload = {};
    }

    const { title, body, icon, badge, tag, renotify, lang, data } = payload;
    const url = data && typeof data === 'object' ? data.url : payload.url;

    event.waitUntil(
        self.registration.showNotification(title || 'Life3000', {
            body,
            icon: icon || '/icons/icon-192.png',
            badge: badge || '/icons/badge-96.png',
            tag,
            renotify: Boolean(tag && renotify),
            lang,
            data: { url: safePath(url) },
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const data = event.notification.data || {};
    const target = new URL(safePath(data.url), self.location.origin);

    event.waitUntil(
        (async () => {
            const windows = await self.clients.matchAll({
                type: 'window',
                includeUncontrolled: true,
            });

            const exact = windows.find((client) => client.url === target.href);

            if (exact) {
                return exact.focus();
            }

            const sameOrigin = windows.find(
                (client) => new URL(client.url).origin === self.location.origin,
            );

            if (sameOrigin) {
                try {
                    await sameOrigin.focus();

                    return await sameOrigin.navigate(target.href);
                } catch {
                    return self.clients.openWindow(target.href);
                }
            }

            return self.clients.openWindow(target.href);
        })(),
    );
});
