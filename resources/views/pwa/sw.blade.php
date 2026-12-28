/*
 * Carnival Easy Panel service worker (served at /sw.js, see ServiceWorkerController).
 *
 * What it stores on the device: static files (css, js, fonts, icons) and the offline page.
 * What it never stores or even touches: panel pages, JSON / AJAX answers, POST requests,
 * uploads. Those hold client phones, bills and payments, and devices are shared.
 */
const VERSION = @json($version);
const CACHE = 'carnival-static-' + VERSION;
const OFFLINE_PAGE = '/offline.html';
const STATIC_FILE = /^\/({!! implode('|', $folders) !!})\/.+\.(css|js|woff2?|ttf|otf|eot|svg|png|jpe?g|gif|webp|ico)$/i;

// True when the server already has newer files than this worker cached (see AssetVersionHeader).
let outdated = false;

self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        const cache = await caches.open(CACHE);
        // "reload" skips the browser's own cache, which keeps files for weeks
        await cache.addAll([OFFLINE_PAGE, '/pwa/icon-192.png'].map((url) => new Request(url, { cache: 'reload' })));
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const names = await caches.keys();
        await Promise.all(names
            .filter((name) => name.startsWith('carnival-static-') && name !== CACHE)
            .map((name) => caches.delete(name)));
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;

    if (request.mode === 'navigate') {
        event.respondWith(openPage(request));
        return;
    }

    const url = new URL(request.url);
    if (url.origin === self.location.origin && STATIC_FILE.test(url.pathname) && !request.headers.has('range')) {
        event.respondWith(staticFile(event));
    }
    // everything else goes to the network as if this worker did not exist
});

// Pages always come from the server and are never stored. No connection: the offline page.
async function openPage(request) {
    try {
        const response = await fetch(request);
        const serverVersion = response.headers.get('X-Asset-Version');
        if (serverVersion) outdated = serverVersion !== VERSION;
        return response;
    } catch (error) {
        const cache = await caches.open(CACHE);
        return (await cache.match(OFFLINE_PAGE)) || Response.error();
    }
}

async function staticFile(event) {
    const request = event.request;
    // "no-cache" asks the server whether the browser's copy is still the current one
    if (outdated) return fetch(request, { cache: 'no-cache' });

    const cache = await caches.open(CACHE);
    const saved = await cache.match(request);
    if (saved) return saved;

    const response = await fetch(request, { cache: 'no-cache' });
    if (response.status === 200 && response.type === 'basic') {
        event.waitUntil(cache.put(request, response.clone()).catch(() => {}));
    }
    return response;
}

// Team chat web push (App\Services\WebPush): arrives even when the panel is closed. When a panel
// page is on screen it plays its own sound and pop-up, so it is only told to look now.
self.addEventListener('push', (event) => {
    let data = {};
    try { data = event.data ? event.data.json() : {}; } catch (e) { data = {}; }
    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        if (data.id) windows.forEach((w) => w.postMessage({ type: 'panel-chat-push', id: data.id }));
        // only chat messages (they carry an id) are shown by the page itself; other notices always pop up
        if (data.id && windows.some((w) => w.visibilityState === 'visible')) return;
        await self.registration.showNotification(data.title || 'Team chat', {
            body: data.body || 'New message',
            tag: data.tag || 'panel-chat',
            renotify: true,
            icon: '/pwa/icon-192.png',
            badge: '/pwa/icon-192.png',
            vibrate: [200, 100, 200],
            data: { url: data.url || '/chat' },
        });
    })());
});

// Team chat notifications (shown here or by the page with registration.showNotification): a tap opens the chat.
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = (event.notification.data && event.notification.data.url) || '/chat';
    event.waitUntil((async () => {
        const open = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        for (const client of open) {
            if (new URL(client.url).origin === self.location.origin && 'focus' in client) {
                await client.focus();
                return client.navigate ? client.navigate(url) : undefined;
            }
        }
        return self.clients.openWindow(url);
    })());
});
