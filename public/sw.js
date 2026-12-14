self.addEventListener('push', (event) => {
    const payload = event.data ? event.data.json() : {};
    const data = payload.data || payload;

    event.waitUntil(self.registration.showNotification(data.judul || 'Slip Gaji', {
        body: data.pesan || payload.body || '',
        icon: '/icons/slip-gaji-192.png',
        badge: '/icons/slip-gaji-192.png',
        tag: data.tag || payload.tag || 'slip-gaji',
        data: {
            url: data.url || '/notifikasi',
        },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const tujuan = new URL(event.notification.data?.url || '/notifikasi', self.location.origin);
    if (tujuan.origin !== self.location.origin) {
        return;
    }

    event.waitUntil(clients.matchAll({ type: 'window', includeUncontrolled: true }).then((jendela) => {
        for (const tab of jendela) {
            if ('focus' in tab) {
                return tab.navigate(tujuan.href).then(() => tab.focus());
            }
        }

        return clients.openWindow(tujuan.href);
    }));
});
