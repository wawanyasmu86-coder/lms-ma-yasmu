// Remove the worker from the previous PWA when this package replaces it.
self.addEventListener('install', event => event.waitUntil(self.skipWaiting()));
self.addEventListener('activate', event => event.waitUntil((async () => {
    const prefix = 'yasmu-akidah:' + new URL(self.registration.scope).pathname + ':';
    for (const name of await caches.keys()) {
        if (name.startsWith(prefix)) await caches.delete(name);
    }
    await self.registration.unregister();
})()));
