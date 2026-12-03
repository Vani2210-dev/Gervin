// Minimal PWA Service Worker for Gervin Wood
// Network-first pass-through (never caches dynamic Laravel HTML/CSRF responses)
self.addEventListener('install', (event) => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', (event) => {
    // Pass all requests directly to network so auth/CSRF/data are always fresh
    if (event.request.method !== 'GET') return;
    event.respondWith(fetch(event.request));
});
