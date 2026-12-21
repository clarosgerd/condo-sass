import { router } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import {
    dismissRejected,
    GATE_CHANGED,
    keepGateOffline,
    pending,
    rejected,
    syncGate,
} from '@/lib/offline-gate';
import type { QueuedItem, RejectedItem, SyncOutcome } from '@/lib/offline-gate';

const RETRY_MS = 30_000;
const REFRESH_COPY_MS = 5 * 60_000;

export type OfflineGate = {
    online: boolean;
    /** Un envío falló por red aunque el teléfono diga que tiene señal (wifi sin internet, servidor caído). */
    unreachable: () => void;
    queued: QueuedItem[];
    rejected: RejectedItem[];
    warnings: string[];
    problem: string | null;
    syncing: boolean;
    sync: () => Promise<void>;
    dismissRejected: () => Promise<void>;
    dismissWarnings: () => void;
};

/**
 * Z3 (ACC-14): el estado de la portería sin conexión para la pantalla del guardia. Manda la cola sola
 * al volver la señal y cada RETRY_MS mientras quede algo, y con señal renueva la copia de la portería
 * que guarda el service worker.
 *
 * Sin conexión es `navigator.onLine` falso o un envío que falló por red: con wifi sin internet el
 * teléfono dice que tiene señal. En ese caso se reintenta cada RETRY_MS y vuelve solo.
 */
export function useOfflineGate(
    condominiumId: number | null,
    syncUrl: string,
): OfflineGate {
    const [signal, setSignal] = useState(() =>
        typeof navigator === 'undefined' ? true : navigator.onLine,
    );
    const [reachable, setReachable] = useState(true);
    const online = signal && reachable;
    const [queued, setQueued] = useState<QueuedItem[]>([]);
    const [failed, setFailed] = useState<RejectedItem[]>([]);
    const [warnings, setWarnings] = useState<string[]>([]);
    const [problem, setProblem] = useState<string | null>(null);
    const [syncing, setSyncing] = useState(false);

    const load = useCallback(async () => {
        if (condominiumId === null || typeof indexedDB === 'undefined') {
            return;
        }

        const [items, rejectedItems] = await Promise.all([
            pending(condominiumId),
            rejected(condominiumId),
        ]);
        setQueued(items);
        setFailed(rejectedItems);
    }, [condominiumId]);

    const sync = useCallback(async () => {
        if (condominiumId === null || typeof indexedDB === 'undefined') {
            return;
        }

        setSyncing(true);
        let outcome: SyncOutcome;

        try {
            outcome = await syncGate(syncUrl, condominiumId);
        } finally {
            setSyncing(false);
        }

        if (!outcome.ok) {
            setReachable(outcome.reason !== 'network');
            setProblem(
                outcome.reason === 'session'
                    ? 'Tu sesión venció. Volvé a entrar para enviar lo pendiente: queda guardado en este teléfono.'
                    : outcome.reason === 'server'
                      ? 'El servidor no pudo recibir lo pendiente. Se vuelve a intentar solo.'
                      : null,
            );

            return;
        }

        setReachable(true);
        setProblem(null);

        if (outcome.warnings.length > 0) {
            setWarnings((current) => [...current, ...outcome.warnings]);
        }

        if (outcome.sent > 0) {
            router.reload({ only: ['inside', 'inside_total', 'exited_today'] });
        }
    }, [condominiumId, syncUrl]);

    useEffect(() => {
        void load();
        const reload = () => void load();
        const up = () => {
            setSignal(true);
            setReachable(true);
            void sync();
        };
        const down = () => setSignal(false);

        window.addEventListener(GATE_CHANGED, reload);
        window.addEventListener('online', up);
        window.addEventListener('offline', down);

        return () => {
            window.removeEventListener(GATE_CHANGED, reload);
            window.removeEventListener('online', up);
            window.removeEventListener('offline', down);
        };
    }, [load, sync]);

    const hasQueued = queued.length > 0;

    // Con algo en la cola se intenta aunque el servidor no haya respondido: así se nota cuando vuelve.
    useEffect(() => {
        if (!signal || !hasQueued) {
            return;
        }

        void sync();
        const timer = window.setInterval(() => void sync(), RETRY_MS);

        return () => window.clearInterval(timer);
    }, [signal, hasQueued, sync]);

    // Sin nada en la cola no hay con qué probar: pasado un rato se vuelve a intentar con la red, y si
    // el próximo envío falla, vuelve a quedar sin conexión.
    useEffect(() => {
        if (reachable || hasQueued) {
            return;
        }

        const timer = window.setTimeout(() => setReachable(true), RETRY_MS);

        return () => window.clearTimeout(timer);
    }, [reachable, hasQueued]);

    useEffect(() => {
        if (!online) {
            return;
        }

        keepGateOffline();
        const timer = window.setInterval(keepGateOffline, REFRESH_COPY_MS);

        return () => window.clearInterval(timer);
    }, [online]);

    return {
        online,
        unreachable: () => setReachable(false),
        queued,
        rejected: failed,
        warnings,
        problem,
        syncing,
        sync,
        dismissRejected: async () => {
            if (condominiumId !== null) {
                await dismissRejected(condominiumId);
            }
        },
        dismissWarnings: () => setWarnings([]),
    };
}
