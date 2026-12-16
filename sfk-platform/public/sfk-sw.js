/*
 * Service worker of the system (Core states.js registers it; user 2026-12-16): a page opened without a connection gets
 * the offline page (/offline.html) instead of the browser's error, and reloads itself when the connection is back.
 * It keeps NOTHING of the people's data: only that one static page is cached; every other request goes to the network
 * as before (navigation preload, so pages are not slower).
 */
const CACHE = 'sfk-offline-v1';
const OFFLINE = '/offline.html';

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.add(new Request(OFFLINE, { cache: 'reload' }))));
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        if (self.registration.navigationPreload) {
            await self.registration.navigationPreload.enable();
        }
        const keys = await caches.keys();
        await Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key)));
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', (event) => {
    if (event.request.mode !== 'navigate') {
        return;
    }
    event.respondWith((async () => {
        try {
            const preloaded = await event.preloadResponse;
            if (preloaded) {
                return preloaded;
            }
            return await fetch(event.request);
        } catch (error) {
            const cache = await caches.open(CACHE);
            return (await cache.match(OFFLINE)) || Response.error();
        }
    })());
});
