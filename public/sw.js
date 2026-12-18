/*
 * J3 (PLT-03): service worker de la app instalable.
 *
 * - Páginas: siempre de la red (los datos son de cobranza: nada viejo). Sin conexión, la página
 *   offline.html.
 * - Ícono de la página sin conexión: de la caché (se guarda al instalar).
 * - /build/assets/: llevan hash en el nombre y no cambian, así que van de la caché si ya están.
 *   Se guardan las últimas MAX_ASSETS.
 * - Todo lo demás (API, visitas de Inertia, descargas, POST) pasa directo a la red.
 *
 * Al cambiar este archivo, subir VERSION: el navegador instala el nuevo y borra las cachés viejas.
 */
const VERSION = 'v1';
const SHELL = `condo-shell-${VERSION}`;
const ASSETS = 'condo-assets';
const OFFLINE = '/offline.html';
const PRECACHE = [OFFLINE, '/icons/icon-192.png', '/favicon.svg'];
const MAX_ASSETS = 120;

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(SHELL)
            .then((cache) => cache.addAll(PRECACHE))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) =>
                Promise.all(
                    keys
                        .filter((key) => key !== SHELL && key !== ASSETS)
                        .map((key) => caches.delete(key)),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

async function trimAssets() {
    const cache = await caches.open(ASSETS);
    const keys = await cache.keys();

    await Promise.all(
        keys
            .slice(0, Math.max(0, keys.length - MAX_ASSETS))
            .map((key) => cache.delete(key)),
    );
}

async function fromCacheOrNetwork(request) {
    const cached = await caches.match(request);

    if (cached) {
        return cached;
    }

    const response = await fetch(request);

    if (response.ok) {
        const cache = await caches.open(ASSETS);
        await cache.put(request, response.clone());
        void trimAssets();
    }

    return response;
}

async function pageOrOffline(request) {
    try {
        return await fetch(request);
    } catch {
        return (await caches.match(OFFLINE)) ?? Response.error();
    }
}

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(pageOrOffline(request));

        return;
    }

    // Lo que usa la página sin conexión (su ícono), también sin red.
    if (PRECACHE.includes(url.pathname) && url.pathname !== OFFLINE) {
        event.respondWith(
            caches.match(request).then((cached) => cached ?? fetch(request)),
        );

        return;
    }

    if (url.pathname.startsWith('/build/assets/')) {
        event.respondWith(fromCacheOrNetwork(request));
    }
});
