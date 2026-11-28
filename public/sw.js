/*
 * Minimal service worker so ATIERA can be installed as an app. It caches nothing itself and has no fetch
 * handler, so every request goes to the network as usual: PHP pages keep their no-cache headers, and
 * versioned CSS, JS and fonts (?v=…) stay in the browser's normal HTTP cache.
 */
self.addEventListener('install', (event) => {
    event.waitUntil(self.skipWaiting());
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});
