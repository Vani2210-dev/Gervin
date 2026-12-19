// Minimal PWA Service Worker for Gervin Wood
// Do not call event.respondWith() so browser natively handles navigation, redirects, CSRF, and downloads.
self.addEventListener('install', (event) => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', () => {
    // Pass-through: let browser handle requests natively without FetchEvent interception
});
