// Web Push, loaded into the generated service worker (vite.config.js, workbox.importScripts).
// Payload: WebPushMessage of the server (App\Notifications\ChoreNotification).

self.addEventListener('push', (event) => {
    let message = {};
    try {
        message = event.data?.json() ?? {};
    } catch {
        message = { title: event.data?.text() ?? 'Chorelist' };
    }
    const { title = 'Chorelist', ...options } = message;

    event.waitUntil(self.registration.showNotification(title, options));
});

// Opens the app at the notification's page, reusing an open window.
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL(event.notification.data?.url ?? '/', self.location.origin).href;
    const actionUrl = event.action ? event.notification.data?.actions?.[event.action] : null;

    event.waitUntil((async () => {
        // A button ("Done", "Tomorrow"): the server writes the completion through the signed URL. Silent on success
        // (the notification is gone, the app picks the change up on its next pull); if anything fails the app opens
        // at the task instead.
        if (actionUrl) {
            try {
                const response = await fetch(actionUrl, { method: 'POST', headers: { Accept: 'application/json' }, credentials: 'omit' });
                if (response.ok) return;
            } catch {
                // Offline: fall through and open the app.
            }
        }

        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const open = windows.find((client) => new URL(client.url).origin === self.location.origin);
        if (open) {
            await open.focus();
            return open.navigate(url).catch(() => open.postMessage({ type: 'navigate', url }));
        }

        return self.clients.openWindow(url);
    })());
});
