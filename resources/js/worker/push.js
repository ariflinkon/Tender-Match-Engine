// The push carries no content. This asks the app what to show.
self.addEventListener('push', (event) => {
    event.waitUntil(
        fetch(LATEST, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then((response) => (response.ok ? response.json() : null))
            .catch(() => null)
            .then((alert) =>
                self.registration.showNotification(alert?.title ?? 'Tender Match Engine', {
                    body: alert?.body ?? '',
                    icon: ICON,
                    data: { url: alert?.url ?? HOME },
                }),
            ),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    event.waitUntil(self.clients.openWindow(event.notification.data.url));
});
