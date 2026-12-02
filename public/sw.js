/*
 * Clubarr's service worker: so Clubarr can be added to the home screen as an
 * app, and for push notifications. It keeps nothing offline and lets every
 * request go to the server as normal (nothing personal is ever cached here).
 * A push carries no words: on a push it asks Clubarr, with the member's own
 * sign-in, what the new messages are.
 */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));
self.addEventListener('fetch', () => {});

self.addEventListener('push', (event) => {
    event.waitUntil((async () => {
        let messages = [];
        try {
            const response = await fetch('/push/inbox', { credentials: 'same-origin', cache: 'no-store' });
            if (response.ok) {
                messages = (await response.json()).messages || [];
            }
        } catch (e) {}
        if (messages.length === 0) {
            messages = [{ title: self.registration.scope.replace(/^https?:\/\//, '').replace(/\/$/, ''), body: '' }];
        }
        for (const m of messages) {
            await self.registration.showNotification(String(m.title).slice(0, 150), { body: String(m.body).slice(0, 300), icon: '/clubarr-icon.png', badge: '/clubarr-icon.png' });
        }
    })());
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    event.waitUntil((async () => {
        const open = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        if (open.length > 0) {
            return open[0].focus();
        }
        return self.clients.openWindow('/');
    })());
});
