self.addEventListener('install', (e) => {
  e.waitUntil(
    caches.open('gadgetgo-v1').then((cache) => cache.addAll([
      '/',
      '/sell_page.php',
      // Add other assets
    ])),
  );
});

self.addEventListener('fetch', (e) => {
  e.respondWith(
    caches.match(e.request).then((response) => response || fetch(e.request)),
  );
});