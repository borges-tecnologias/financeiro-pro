self.addEventListener('push', function(event) {
    let data = {};
    if (event.data) {
        data = event.data.json();
    }
    
    const title = data.title || 'Alerta Financeiro';
    const options = {
        body: data.body || 'Você tem novas notificações.',
        icon: '/icon.png',
        badge: '/icon.png',
        vibrate: [200, 100, 200],
        data: {
            url: data.url || '/'
        }
    };

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', function(event) {
    event.notification.close();
    // Abre a página do sistema ao clicar na notificação
    event.waitUntil(clients.openWindow(event.notification.data.url));
});
