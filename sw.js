/**
 * Service Worker – nur für Angriffswarnungen (Web Push). Kein Caching, kein Offline-Modus.
 * Liegt im Wurzelverzeichnis, damit sein Bereich (scope) das ganze Spiel umfasst.
 */
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) { e.waitUntil(self.clients.claim()); });

self.addEventListener('push', function (e) {
    var d = {};
    try { d = e.data ? e.data.json() : {}; } catch (_) { d = { body: e.data ? e.data.text() : '' }; }
    e.waitUntil(self.registration.showNotification(d.title || 'Die Ewigen', {
        body: d.body || '',
        tag: d.tag || 'die-ewigen',
        icon: self.registration.scope + 'assets/img/icons/icon-192.png',
        badge: self.registration.scope + 'assets/img/icons/icon-192.png',
        renotify: true,
        requireInteraction: false,
        data: { url: d.url || self.registration.scope }
    }));
});

self.addEventListener('notificationclick', function (e) {
    e.notification.close();
    var url = (e.notification.data && e.notification.data.url) || self.registration.scope;
    e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
        for (var i = 0; i < list.length; i++) {
            if (list[i].url === url && 'focus' in list[i]) return list[i].focus();
        }
        return self.clients.openWindow(url);
    }));
});
