/*
 * Service Worker – Salteñería Cupesí
 *
 * Permite abrir "Registrar venta" sin internet:
 *  - /ventas/create: primero la red (y se guarda la copia); sin red, la copia.
 *  - Imágenes de productos (/images, /storage): primero la copia guardada.
 *  - Otras páginas sin red: página offline.html.
 * Nunca se guardan peticiones POST ni respuestas de otras páginas del sistema.
 */
const CACHE = 'cupesi-v1';
const PAGINA_VENTA = '/ventas/create';
const PRECARGA = ['/offline.html', '/js/ventas-offline.js', '/manifest.json', '/images/icono.svg'];

self.addEventListener('install', event => {
    event.waitUntil(caches.open(CACHE).then(cache => cache.addAll(PRECARGA)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', event => {
    event.waitUntil(
        caches.keys()
            .then(claves => Promise.all(claves.filter(c => c !== CACHE).map(c => caches.delete(c))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', event => {
    const req = event.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    if (url.pathname === PAGINA_VENTA) {
        event.respondWith(
            fetch(req)
                .then(resp => {
                    // Solo se guarda la pantalla real (no una redirección al login).
                    if (resp.ok && !resp.redirected) {
                        const copia = resp.clone();
                        caches.open(CACHE).then(cache => cache.put(PAGINA_VENTA, copia));
                    }
                    return resp;
                })
                .catch(() => caches.match(PAGINA_VENTA).then(copia => copia || caches.match('/offline.html')))
        );
        return;
    }

    if (url.pathname.startsWith('/images/') || url.pathname.startsWith('/storage/')) {
        event.respondWith(
            caches.match(req).then(copia => copia || fetch(req).then(resp => {
                if (resp.ok) {
                    const clon = resp.clone();
                    caches.open(CACHE).then(cache => cache.put(req, clon));
                }
                return resp;
            }))
        );
        return;
    }

    if (url.pathname === '/js/ventas-offline.js') {
        event.respondWith(
            fetch(req)
                .then(resp => {
                    if (resp.ok) {
                        const clon = resp.clone();
                        caches.open(CACHE).then(cache => cache.put(req, clon));
                    }
                    return resp;
                })
                .catch(() => caches.match(req, { ignoreSearch: true }))
        );
        return;
    }

    if (req.mode === 'navigate') {
        event.respondWith(fetch(req).catch(() => caches.match('/offline.html')));
    }
});
