/**
 * J3 (PLT-03): app instalable. Registra el service worker (public/sw.js) y guarda el pedido de
 * instalación de Chrome/Android, que llega una sola vez y puede llegar antes de que se monte la
 * pantalla que lo usa.
 */

type InstallPrompt = Event & {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
};

let installPrompt: InstallPrompt | null = null;
const listeners = new Set<() => void>();

function notify(): void {
    listeners.forEach((listener) => listener());
}

export function setupPwa(): void {
    if (typeof window === 'undefined') {
        return;
    }

    window.addEventListener('beforeinstallprompt', (event) => {
        // Sin el banner propio de Chrome: lo ofrece el inicio con su botón.
        event.preventDefault();
        installPrompt = event as InstallPrompt;
        notify();
    });

    window.addEventListener('appinstalled', () => {
        installPrompt = null;
        notify();
    });

    // En desarrollo no: el service worker guardaría los archivos de Vite.
    if (import.meta.env.PROD && 'serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            void navigator.serviceWorker.register('/sw.js');
        });
    }
}

export function isStandalone(): boolean {
    return (
        window.matchMedia('(display-mode: standalone)').matches ||
        (navigator as Navigator & { standalone?: boolean }).standalone === true
    );
}

/** iPhone o iPad con Safari: ahí no hay pedido de instalación, se instala desde Compartir. */
export function isIos(): boolean {
    return (
        /iphone|ipad|ipod/i.test(navigator.userAgent) ||
        (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)
    );
}

export function canPromptInstall(): boolean {
    return installPrompt !== null;
}

export async function promptInstall(): Promise<boolean> {
    if (!installPrompt) {
        return false;
    }

    const prompt = installPrompt;
    installPrompt = null;
    notify();
    await prompt.prompt();

    return (await prompt.userChoice).outcome === 'accepted';
}

export function onInstallChange(listener: () => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
}
