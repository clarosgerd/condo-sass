/**
 * PE3 (PER-05): las marcas del personal que portería toma sin conexión, en IndexedDB.
 *
 * - Base aparte de la de visitas (`condo-personal`), así la de portería no cambia de versión.
 * - `package`: el personal de hoy del condominio (`porteria/personal/paquete`), para reconocer la
 *   credencial sin red por el SHA-256 del token.
 * - `queue`: las marcas sin enviar, con la hora del teléfono. Se mandan en un lote a
 *   `porteria/personal/sincronizar`; el servidor es idempotente por `client_uuid`.
 * - Al cerrar sesión se borra todo (`clearOfflineStaff`).
 */
import { uuidv7 } from '@/lib/offline-gate';
import {
    packageMethod as staffPackage,
    sync as staffSync,
} from '@/routes/condominium/staff/gate';

const DB_NAME = 'condo-personal';
const DB_VERSION = 1;
const QUEUE = 'queue';
const PACKAGE = 'package';

export const STAFF_CHANGED = 'condo-staff-changed';

export type GateStaff = {
    id: number;
    name: string;
    position_label: string;
    credential_hash: string | null;
    expected: string[];
    last_kind: 'in' | 'out' | null;
    photo: boolean;
};

export type StaffPackage = {
    condominium_id: number;
    generated_at: string;
    staff: GateStaff[];
};

export type QueuedMark = {
    client_uuid: string;
    condominium_id: number;
    staff_member_id: number;
    kind: 'in' | 'out';
    marked_at: string;
    // Solo para mostrarlo mientras espera.
    name: string;
};

export type StaffSyncOutcome = {
    sent: number;
    rejected: { name: string; reasons: string[] }[];
};

function open(): Promise<IDBDatabase> {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open(DB_NAME, DB_VERSION);
        request.onupgradeneeded = () => {
            const db = request.result;

            if (!db.objectStoreNames.contains(QUEUE)) {
                db.createObjectStore(QUEUE, { keyPath: 'client_uuid' });
            }

            if (!db.objectStoreNames.contains(PACKAGE)) {
                db.createObjectStore(PACKAGE, { keyPath: 'condominium_id' });
            }
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

async function run<T>(
    store: string,
    mode: IDBTransactionMode,
    work: (store: IDBObjectStore) => IDBRequest<T> | void,
): Promise<T | undefined> {
    const db = await open();

    try {
        return await new Promise<T | undefined>((resolve, reject) => {
            const transaction = db.transaction(store, mode);
            const request = work(transaction.objectStore(store));
            transaction.oncomplete = () => resolve(request?.result);
            transaction.onerror = () => reject(transaction.error);
            transaction.onabort = () => reject(transaction.error);
        });
    } finally {
        db.close();
    }
}

function changed(): void {
    window.dispatchEvent(new Event(STAFF_CHANGED));
}

export function xsrfHeaders(): Record<string, string> {
    const cookie = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));

    return {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-XSRF-TOKEN': cookie ? decodeURIComponent(cookie.split('=')[1]) : '',
    };
}

export async function savedPackage(
    condominiumId: number,
): Promise<StaffPackage | null> {
    return (
        (await run<StaffPackage>(PACKAGE, 'readonly', (store) =>
            store.get(condominiumId),
        )) ?? null
    );
}

/** Baja el personal de hoy y lo guarda. Sin red devuelve el que había. */
export async function refreshPackage(
    condominiumId: number,
): Promise<StaffPackage | null> {
    try {
        const response = await fetch(staffPackage().url, {
            headers: { Accept: 'application/json' },
        });

        if (response.ok) {
            const pkg = (await response.json()) as StaffPackage;
            await run(PACKAGE, 'readwrite', (store) => {
                store.put(pkg);
            });

            return pkg;
        }
    } catch {
        // Sin conexión: queda el guardado.
    }

    return savedPackage(condominiumId);
}

export async function queueMark(
    mark: Omit<QueuedMark, 'client_uuid'> & { client_uuid?: string },
): Promise<void> {
    await run(QUEUE, 'readwrite', (store) => {
        store.put({ ...mark, client_uuid: mark.client_uuid ?? uuidv7() });
    });
    changed();
}

export async function pendingMarks(
    condominiumId: number,
): Promise<QueuedMark[]> {
    const all = ((await run<QueuedMark[]>(QUEUE, 'readonly', (store) =>
        store.getAll(),
    )) ?? []) as QueuedMark[];

    return all
        .filter((mark) => mark.condominium_id === condominiumId)
        .sort((one, other) => one.marked_at.localeCompare(other.marked_at));
}

export async function pendingMarksCount(): Promise<number> {
    return (
        (await run<number>(QUEUE, 'readonly', (store) => store.count())) ?? 0
    );
}

/**
 * Manda la cola del condominio. Lo creado, repetido o rechazado sale de la cola (lo rechazado no se
 * va a aceptar igual: se le muestra a portería). Sin red o con error del servidor, null.
 */
export async function syncMarks(
    condominiumId: number,
): Promise<StaffSyncOutcome | null> {
    const queued = await pendingMarks(condominiumId);

    if (queued.length === 0) {
        return { sent: 0, rejected: [] };
    }

    try {
        const response = await fetch(staffSync().url, {
            method: 'POST',
            headers: xsrfHeaders(),
            body: JSON.stringify({
                items: queued.map((mark) => ({
                    client_uuid: mark.client_uuid,
                    staff_member_id: mark.staff_member_id,
                    kind: mark.kind,
                    marked_at: mark.marked_at,
                })),
            }),
        });

        if (!response.ok) {
            return null;
        }

        const body = (await response.json()) as {
            items: {
                client_uuid: string | null;
                status: string;
                errors?: Record<string, string[]>;
            }[];
        };
        const done = new Set(
            body.items.map((item) => item.client_uuid).filter(Boolean),
        );
        const rejected = body.items
            .filter((item) => item.status === 'rejected')
            .map((item) => ({
                name:
                    queued.find((mark) => mark.client_uuid === item.client_uuid)
                        ?.name ?? '',
                reasons: Object.values(item.errors ?? {}).flat(),
            }));

        await run(QUEUE, 'readwrite', (store) => {
            queued
                .filter((mark) => done.has(mark.client_uuid))
                .forEach((mark) => store.delete(mark.client_uuid));
        });
        changed();

        // Lo repetido ya estaba en el servidor (otro envío lo mandó): no se cuenta de nuevo.
        return {
            sent: body.items.filter((item) => item.status === 'created').length,
            rejected,
        };
    } catch {
        return null;
    }
}

/** Al cerrar sesión. */
export async function clearOfflineStaff(): Promise<void> {
    if (typeof indexedDB === 'undefined') {
        return;
    }

    await new Promise<void>((resolve) => {
        const request = indexedDB.deleteDatabase(DB_NAME);
        request.onsuccess = () => resolve();
        request.onerror = () => resolve();
        request.onblocked = () => resolve();
    });
}
