/*
 * CrewHR service worker.
 * Pages always come from the network, so nobody sees another person's or out-of-date HR data;
 * only when the network is down does it show the offline page. Built CSS/JS and icons are
 * cached because their file names change on every build.
 */
const CACHE = 'crewhr-static-v1';
const scopeUrl = (path) => new URL(path, self.registration.scope).toString();
const OFFLINE_URL = scopeUrl('offline.html');

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE)
            .then((cache) => cache.addAll([OFFLINE_URL, scopeUrl('pwa/icon-192.png'), scopeUrl('pwa/icon-512.png')]))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)));
        return;
    }

    const scopePath = new URL(self.registration.scope).pathname;
    const isStatic = url.pathname.startsWith(scopePath + 'build/') || url.pathname.startsWith(scopePath + 'pwa/');
    if (isStatic) {
        event.respondWith(
            caches.match(request).then((cached) => cached || fetch(request).then((response) => {
                if (response.ok) {
                    const copy = response.clone();
                    caches.open(CACHE).then((cache) => cache.put(request, copy));
                }
                return response;
            }))
        );
    }
});
