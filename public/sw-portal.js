const CACHE = 'wp-portal-shell-v3';
const OFFLINE_URL = '/portal-offline.html';

self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        const cache = await caches.open(CACHE);
        await cache.addAll([OFFLINE_URL]);
        self.skipWaiting();
    })());
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key)));
        self.clients.claim();
    })());
});

function shouldCache(url) {
    if (url.origin !== self.location.origin) {
        return false;
    }

    return url.pathname.startsWith('/build/')
        || url.pathname.startsWith('/images/')
        || url.pathname.startsWith('/icons/')
        || url.pathname.startsWith('/fonts/')
        || url.pathname === '/favicon.ico';
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);
    if (url.pathname.startsWith('/livewire') || url.pathname.startsWith('/portal/field-sync')) {
        return;
    }

    if (request.mode === 'navigate') {
        const path = url.pathname;
        // /time-portal/ hoort erbij: dat is de start van de geïnstalleerde app.
        // /time/ alleen, anders valt /time-portal/ ook onder de sticker-paden.
        const isPortal = path.startsWith('/melden')
            || path.startsWith('/time/')
            || path === '/time'
            || path.startsWith('/cp/')
            || path.startsWith('/time-portal/');
        if (!isPortal) {
            return;
        }

        event.respondWith((async () => {
            try {
                // Een navigatieverzoek heeft redirect:manual. fetch(request)
                // geeft bij /time-portal/{tenant} (302 naar /cp/) een
                // opaqueredirect terug; die is geldig voor een navigatie en de
                // browser volgt de doorverwijzing dan zelf. Zelf volgen
                // (redirect:'follow') geeft een "redirected" antwoord, en dat
                // weigert Chrome voor een navigatie: ERR_FAILED.
                return await fetch(request);
            } catch {
                const cached = await caches.match(OFFLINE_URL);
                return cached || new Response('Offline', { status: 503, headers: { 'Content-Type': 'text/plain; charset=utf-8' } });
            }
        })());
        return;
    }

    if (!shouldCache(url)) {
        return;
    }

    event.respondWith((async () => {
        const cache = await caches.open(CACHE);
        const cached = await cache.match(request);
        if (cached) {
            return cached;
        }

        try {
            const response = await fetch(request);
            if (response.ok) {
                cache.put(request, response.clone());
            }
            return response;
        } catch {
            return cached || Response.error();
        }
    })());
});

self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch {
        data = {};
    }

    const title = typeof data.title === 'string' && data.title !== '' ? data.title : 'WinProx';
    const body = typeof data.body === 'string' ? data.body : '';
    const url = typeof data.url === 'string' && data.url !== '' ? data.url : '/';
    const tag = typeof data.tag === 'string' && data.tag !== '' ? data.tag : 'winprox';

    event.waitUntil(self.registration.showNotification(title, {
        body,
        tag,
        icon: '/images/pwa/winprox-192.png',
        badge: '/images/pwa/winprox-badge-96.png?v=2',
        color: '#059669',
        data: { url },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = new URL(event.notification.data?.url || '/', self.location.origin).href;
    event.waitUntil(self.clients.openWindow(target));
});
