/**
 * Push web: avisos en este navegador, con Firebase Cloud Messaging. Firebase se descarga recién al
 * activarlos. Los muestra public/sw.js. En este navegador queda anotado quién los activó: si entra otra
 * persona, se cortan, para que no vea los avisos de la anterior.
 */
import { destroy, show, store } from '@/routes/notifications/device';

export type WebPushConfig = {
    apiKey: string;
    appId: string;
    messagingSenderId: string;
    projectId: string;
    vapidKey: string;
};

export type PushSupport = 'ok' | 'insecure' | 'install' | 'none';

const OWNER = 'push.user';
const SYNCED = 'push.synced';

export function pushSupport(isIos: boolean, standalone: boolean): PushSupport {
    if (!window.isSecureContext) {
        return 'insecure';
    }

    if (
        'serviceWorker' in navigator &&
        'PushManager' in window &&
        'Notification' in window
    ) {
        return 'ok';
    }

    // En iPhone solo hay avisos con la app agregada a la pantalla de inicio.
    return isIos && !standalone ? 'install' : 'none';
}

export function isPushOn(userId: number): boolean {
    return (
        localStorage.getItem(OWNER) === String(userId) &&
        Notification.permission === 'granted'
    );
}

async function send(
    route: { url: string; method: string },
    body?: Record<string, string>,
): Promise<Response> {
    const token = document.cookie
        .split('; ')
        .find((cookie) => cookie.startsWith('XSRF-TOKEN='))
        ?.slice('XSRF-TOKEN='.length);

    const response = await fetch(route.url, {
        method: route.method.toUpperCase(),
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(token ?? ''),
        },
        body: body ? JSON.stringify(body) : undefined,
    });

    if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
    }

    return response;
}

async function register(config: WebPushConfig, userId: number): Promise<void> {
    // El service worker lo registra setupPwa; en desarrollo no hay.
    const worker = await navigator.serviceWorker.getRegistration('/');

    if (!worker) {
        throw new Error('Sin service worker');
    }

    await navigator.serviceWorker.ready;

    const [{ getApps, initializeApp }, { getMessaging, getToken }] =
        await Promise.all([
            import('firebase/app'),
            import('firebase/messaging'),
        ]);
    const { vapidKey, ...options } = config;
    const token = await getToken(
        getMessaging(getApps()[0] ?? initializeApp(options)),
        { vapidKey, serviceWorkerRegistration: worker },
    );

    await send(store(), { token });
    localStorage.setItem(OWNER, String(userId));
    sessionStorage.setItem(SYNCED, String(userId));
}

async function unsubscribe(): Promise<void> {
    localStorage.removeItem(OWNER);
    sessionStorage.removeItem(SYNCED);

    const worker = await navigator.serviceWorker?.getRegistration('/');
    const subscription = await worker?.pushManager?.getSubscription();
    await subscription?.unsubscribe();
}

/** Devuelve false si la persona no dio permiso. */
export async function enablePush(
    config: WebPushConfig,
    userId: number,
): Promise<boolean> {
    // Primero el permiso: el navegador solo lo pregunta como respuesta directa al toque.
    if ((await Notification.requestPermission()) !== 'granted') {
        return false;
    }

    await register(config, userId);

    return true;
}

export async function disablePush(): Promise<void> {
    await send(destroy());
    await unsubscribe();
}

/**
 * En cada página: renueva el registro una vez por sesión del navegador (Firebase cambia el token cada
 * tanto, y al salir el servidor lo borra). Si falla, se reintenta en la próxima.
 */
export async function syncPush(userId: number | null): Promise<void> {
    const owner = localStorage.getItem(OWNER);

    if (userId === null) {
        sessionStorage.removeItem(SYNCED);

        return;
    }

    if (owner === null || sessionStorage.getItem(SYNCED) === String(userId)) {
        return;
    }

    if (owner !== String(userId)) {
        await unsubscribe();

        return;
    }

    if (!('Notification' in window) || Notification.permission !== 'granted') {
        return;
    }

    // Antes de pedir nada: dos páginas seguidas no lo hacen dos veces.
    sessionStorage.setItem(SYNCED, String(userId));

    try {
        const { config } = (await (await send(show())).json()) as {
            config: WebPushConfig | null;
        };

        if (config) {
            await register(config, userId);
        }
    } catch {
        sessionStorage.removeItem(SYNCED);
    }
}
