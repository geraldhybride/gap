// GAP (0.7.0) : service worker. Rien n'est mis en cache sauf la page « hors connexion » : GAP lit toujours le serveur.
// Reçoit les notifications (Web Push) et ouvre GAP à la bonne page au toucher.
const VERSION = 'gap-0.7.0';
const OFFLINE = '/hors-connexion.html';

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(VERSION).then((cache) => cache.add(OFFLINE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys()
        .then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k))))
        .then(() => self.clients.claim()));
});

self.addEventListener('fetch', (event) => {
    if (event.request.mode !== 'navigate') return;
    event.respondWith(fetch(event.request).catch(() => caches.match(OFFLINE)));
});

self.addEventListener('push', (event) => {
    let data = {};
    try { data = event.data ? event.data.json() : {}; } catch (e) { data = { title: 'GAP', body: event.data ? event.data.text() : '' }; }
    event.waitUntil(self.registration.showNotification(data.title || 'GAP', {
        body: data.body || '',
        icon: '/icons/gap-192.png',
        badge: '/icons/gap-badge-96.png',
        tag: data.tag || undefined,
        data: { url: data.url || '/' },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL(event.notification.data?.url || '/', self.location.origin);
    if (url.origin !== self.location.origin) return;
    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((wins) => {
        for (const win of wins) {
            if (new URL(win.url).origin === url.origin && 'focus' in win) {
                return win.navigate(url.href).then((w) => (w || win).focus());
            }
        }
        return self.clients.openWindow(url.href);
    }));
});
