// Private pages always come from the network. Never store logs, tokens or API responses.
self.addEventListener('install', event => event.waitUntil(self.skipWaiting()));
self.addEventListener('activate', event => event.waitUntil(self.clients.claim()));
self.addEventListener('fetch', event => {
    const req = event.request;
    if (req.mode !== 'navigate' || req.method !== 'GET' || new URL(req.url).origin !== self.location.origin) return;
    event.respondWith(fetch(req).catch(() => {
        const fr = self.navigator.language.startsWith('fr');
        const text = fr ? 'Connexion indisponible' : 'Connection unavailable';
        return new Response('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Logivelle</title><style>body{background:#10141a;color:white;font:16px system-ui;text-align:center;padding:20vh 1rem}a{color:#54e2b9}</style><h1>Logivelle</h1><p>'+text+'</p><a href="">'+(fr?'Réessayer':'Retry')+'</a>', {
            status:503,headers:{'Content-Type':'text/html; charset=utf-8','Cache-Control':'no-store'}
        });
    }));
});

function destination(data) {
    if (Number.isSafeInteger(data?.project) && data.project > 0 && /^(daily|weekly|monthly)\|\d{4}-\d{2}-\d{2}\|[01]$/.test(data.report)) {
        const [cadence,date,compare] = data.report.split('|');
        return '/reports?application='+data.project+'&cadence='+cadence+'&date='+date+'&compare='+compare;
    }
    return Number.isSafeInteger(data?.project) && data.project > 0
        ? '/' + data.project + (data.agent === true ? '/agents' : data.monitor === true ? '/ops/monitors' : '') : '/';
}

self.addEventListener('push', event => {
    let data;
    try { data = event.data?.json(); } catch {}
    event.waitUntil(self.registration.showNotification('Logivelle', {
        body: data?.body || 'Logivelle', icon:'/app-icon.png', data:{project:data?.project, monitor:data?.monitor, agent:data?.agent, report:data?.report}
    }));
});
self.addEventListener('notificationclick', event => {
    event.notification.close();
    const url = new URL(destination(event.notification.data), self.location.origin).href;
    event.waitUntil(self.clients.matchAll({type:'window'}).then(windows => {
        const match = windows.find(client => client.url === url);
        return match ? match.focus() : self.clients.openWindow(url);
    }));
});
