/*
 * J3 (PLT-03): service worker de la app instalable.
 *
 * - Páginas: siempre de la red (los datos son de cobranza: nada viejo). Sin conexión, la página
 *   offline.html.
 * - Ícono de la página sin conexión: de la caché (se guarda al instalar).
 * - /build/assets/: llevan hash en el nombre y no cambian, así que van de la caché si ya están.
 *   Se guardan las últimas MAX_ASSETS.
 * - Avisos (push web): los manda FCM; acá se muestran y, al tocarlos, se abre su página.
 * - Portería (Z3): la página también va de la red, pero se guarda una copia para abrirla sin
 *   conexión, junto con los archivos de /build/assets/ que nombra. La pide la propia portería
 *   (mensaje `cache-gate`) y se borra al cerrar sesión (`clear-gate`). Una copia que el servidor
 *   redirigió (al login, por ejemplo) no se guarda.
 * - Todo lo demás (API, visitas de Inertia, descargas, POST) pasa directo a la red.
 *
 * Al cambiar este archivo, subir VERSION: el navegador instala el nuevo y borra las cachés viejas.
 */
const VERSION = 'v4';
const SHELL = `condo-shell-${VERSION}`;
const ASSETS = 'condo-assets';
const GATE_CACHE = 'condo-gate';
const GATE = '/condominio/porteria';
const GATE_ENTRY = 'resources/js/pages/condominium/access/gate.tsx';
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
                        .filter(
                            (key) =>
                                key !== SHELL &&
                                key !== ASSETS &&
                                key !== GATE_CACHE,
                        )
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
        const gate =
            new URL(request.url).pathname === GATE
                ? await (await caches.open(GATE_CACHE)).match(GATE)
                : undefined;

        return gate ?? (await caches.match(OFFLINE)) ?? Response.error();
    }
}

// Z3: la copia de la portería y lo que necesita para arrancar (JS, CSS y precargas con hash).
async function cacheGate() {
    const response = await fetch(GATE, {
        credentials: 'same-origin',
        headers: { Accept: 'text/html' },
    });

    if (
        !response.ok ||
        response.redirected ||
        new URL(response.url).pathname !== GATE
    ) {
        return;
    }

    const html = await response.clone().text();
    const assets = [
        ...new Set(
            // @vite escribe la URL completa: se toma solo la ruta.
            [
                ...html.matchAll(
                    /["'](?:https?:\/\/[^/"']+)?(\/build\/assets\/[^"'?#]+)["']/g,
                ),
            ].map((match) => match[1]),
        ),
    ];
    const cache = await caches.open(ASSETS);

    // Z4: lo que la portería carga después (el lector de QR), sacado del manifiesto de Vite.
    assets.push(...(await gateChunks()));

    await Promise.all(
        [...new Set(assets)].map(async (asset) => {
            if (!(await cache.match(asset))) {
                const file = await fetch(asset);

                if (file.ok) {
                    await cache.put(asset, file);
                }
            }
        }),
    );
    await (await caches.open(GATE_CACHE)).put(GATE, response);
}

/**
 * Los archivos de la portería según el manifiesto: sus imports en profundidad y, de los imports
 * dinámicos, solo los suyos (no los de app.tsx, que serían todas las páginas).
 */
async function gateChunks() {
    try {
        const manifest = await (await fetch('/build/manifest.json')).json();
        const found = new Set();
        const walk = (key, dynamic) => {
            const chunk = manifest[key];

            if (!chunk || found.has(chunk.file)) {
                return;
            }

            found.add(chunk.file);
            (chunk.css ?? []).forEach((file) => found.add(file));
            (chunk.imports ?? []).forEach((child) => walk(child, false));

            if (dynamic) {
                (chunk.dynamicImports ?? []).forEach((child) =>
                    walk(child, false),
                );
            }
        };
        walk(GATE_ENTRY, true);

        return [...found].map((file) => `/build/${file}`);
    } catch {
        return [];
    }
}

self.addEventListener('message', (event) => {
    if (event.origin && event.origin !== self.location.origin) {
        return;
    }

    if (event.data?.type === 'cache-gate') {
        event.waitUntil(cacheGate().catch(() => undefined));
    }

    if (event.data?.type === 'clear-gate') {
        event.waitUntil(caches.delete(GATE_CACHE));
    }
});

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

self.addEventListener('push', (event) => {
    let payload = {};

    try {
        payload = event.data?.json() ?? {};
    } catch {
        // Un aviso que no se entiende igual se muestra: el navegador lo exige.
    }

    const { notification = {}, data = {} } = payload;

    event.waitUntil(
        self.registration.showNotification(
            notification.title ?? 'Tenés un aviso',
            {
                body: notification.body ?? '',
                icon: '/icons/icon-192.png',
                // Con la misma etiqueta, el aviso nuevo reemplaza al anterior.
                ...(data.tag ? { tag: data.tag, renotify: true } : {}),
                data: { url: data.url ?? '/dashboard' },
            },
        ),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    // Solo la ruta: siempre se abre en este sitio, aunque el aviso traiga otro dominio.
    const { pathname, search } = new URL(
        event.notification.data?.url ?? '/dashboard',
        self.location.origin,
    );
    const target = self.location.origin + pathname + search;

    event.waitUntil(
        self.clients
            .matchAll({ type: 'window', includeUncontrolled: true })
            .then((windows) => {
                const open = windows.find((client) => client.url === target);

                return open ? open.focus() : self.clients.openWindow(target);
            }),
    );
});
