/**
 * Z3 (ACC-14): la cola de portería sin conexión, en IndexedDB.
 *
 * - Cada ingreso o salida registrado sin red queda en la cola con su condominio. Se manda en un lote a
 *   `condominio/porteria/sincronizar` (Z1) al volver la señal; el servidor es idempotente, así que
 *   reenviar después de un corte a mitad de camino no duplica.
 * - Lo que el servidor rechaza queda en `rejected` hasta que el guardia lo ve.
 * - Z4: el paquete de Z2 (`porteria/paquete`) queda en `package`, uno por condominio, para reconocer
 *   invitaciones, frecuentes y restringidos sin red.
 * - Solo se manda lo del condominio activo: la ruta usa el de la sesión.
 * - Al cerrar sesión se borra todo, cola incluida (`clearOfflineGate`), y la copia de la portería que
 *   guarda el service worker.
 *
 * Sin `crypto.randomUUID`: no existe fuera de HTTPS (staging va por IP). Los UUID v7 salen de
 * `crypto.getRandomValues`, que sí.
 */

const DB_NAME = 'condo-porteria';
const DB_VERSION = 2;
const QUEUE = 'queue';
const REJECTED = 'rejected';
const PACKAGE = 'package';

export const GATE_CHANGED = 'condo-gate-changed';

export type QueuedEntry = {
    kind: 'entry';
    key: string;
    condominium_id: number;
    client_uuid: string;
    type: string;
    document: string | null;
    name: string | null;
    plate: string | null;
    unit_id: number | null;
    access_point_id: number;
    notes: string | null;
    invitation: string | null;
    entered_at: string;
    // Solo para mostrarlo mientras espera.
    unit_label: string | null;
    point_label: string | null;
};

export type QueuedExit = {
    kind: 'exit';
    key: string;
    condominium_id: number;
    client_uuid: string;
    exited_at: string;
    who: string | null;
};

export type QueuedItem = QueuedEntry | QueuedExit;

export type RejectedItem = {
    key: string;
    condominium_id: number;
    kind: 'entry' | 'exit';
    who: string | null;
    at: string;
    reasons: string[];
};

/** Z2: lo que baja `porteria/paquete`. Solo los campos que usa la portería. */
export type OfflinePackage = {
    condominium_id: number;
    generated_at: string;
    expires_at: string;
    timezone: string;
    units: { id: number; code: string; resident: string | null }[];
    restricted: {
        document: string;
        name: string | null;
        reason: string;
        unit_id: number | null;
    }[];
    frequent: {
        unit_id: number;
        type_label: string;
        name: string;
        document: string;
        plate: string | null;
        days: number[];
        starts_at: string | null;
        ends_at: string | null;
        schedule: string;
        is_active: boolean;
    }[];
    invitations: {
        code: string;
        token_hash: string;
        type: string;
        name: string;
        document: string | null;
        plate: string | null;
        unit_id: number;
        host: string;
        instructions: string | null;
        valid_from: string;
        valid_until: string;
        max_uses: number;
        uses: number;
    }[];
};

export type SyncOutcome =
    | { ok: true; sent: number; rejected: number; warnings: string[] }
    | { ok: false; reason: 'network' | 'session' | 'server' };

type SyncResult = {
    client_uuid: string | null;
    status: string;
    errors?: Record<string, string[]>;
    warnings?: { code: string; message: string }[];
};

/** UUID v7: 48 bits de milisegundos y el resto al azar, con versión y variante. */
export function uuidv7(): string {
    const bytes = new Uint8Array(16);
    crypto.getRandomValues(bytes);
    let ms = Date.now();

    for (let i = 5; i >= 0; i--) {
        bytes[i] = ms % 256;
        ms = Math.floor(ms / 256);
    }

    bytes[6] = (bytes[6] & 0x0f) | 0x70;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (byte) =>
        byte.toString(16).padStart(2, '0'),
    ).join('');

    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

function open(): Promise<IDBDatabase> {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open(DB_NAME, DB_VERSION);
        request.onupgradeneeded = () => {
            const db = request.result;

            if (!db.objectStoreNames.contains(QUEUE)) {
                db.createObjectStore(QUEUE, { keyPath: 'key' });
            }

            if (!db.objectStoreNames.contains(REJECTED)) {
                db.createObjectStore(REJECTED, { keyPath: 'key' });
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
    window.dispatchEvent(new Event(GATE_CHANGED));
}

/** La clave ordena la cola por hora: los ingresos y las salidas salen en el orden en que pasaron. */
function key(): string {
    return `${Date.now().toString().padStart(15, '0')}-${uuidv7()}`;
}

export async function queueEntry(
    entry: Omit<QueuedEntry, 'kind' | 'key'>,
): Promise<void> {
    await run(QUEUE, 'readwrite', (store) => {
        store.put({ ...entry, kind: 'entry', key: key() });
    });
    changed();
}

export async function queueExit(
    exit: Omit<QueuedExit, 'kind' | 'key'>,
): Promise<void> {
    await run(QUEUE, 'readwrite', (store) => {
        store.put({ ...exit, kind: 'exit', key: key() });
    });
    changed();
}

export async function pending(condominiumId: number): Promise<QueuedItem[]> {
    const all = (await run<QueuedItem[]>(QUEUE, 'readonly', (store) =>
        store.getAll(),
    )) as QueuedItem[];

    return all.filter((item) => item.condominium_id === condominiumId);
}

export async function rejected(condominiumId: number): Promise<RejectedItem[]> {
    const all = (await run<RejectedItem[]>(REJECTED, 'readonly', (store) =>
        store.getAll(),
    )) as RejectedItem[];

    return all.filter((item) => item.condominium_id === condominiumId);
}

export async function dismissRejected(condominiumId: number): Promise<void> {
    const keys = (await rejected(condominiumId)).map((item) => item.key);
    await run(REJECTED, 'readwrite', (store) => {
        keys.forEach((itemKey) => store.delete(itemKey));
    });
    changed();
}

export async function pendingCount(): Promise<number> {
    return (
        (await run<number>(QUEUE, 'readonly', (store) => store.count())) ?? 0
    );
}

function xsrf(): string {
    const cookie = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));

    return cookie ? decodeURIComponent(cookie.split('=')[1]) : '';
}

function who(item: QueuedItem): string | null {
    return item.kind === 'exit' ? item.who : (item.name ?? item.document);
}

let syncing: Promise<SyncOutcome> | null = null;

/** Manda la cola del condominio. Una sola a la vez: si ya está mandando, espera esa. */
export function syncGate(
    url: string,
    condominiumId: number,
): Promise<SyncOutcome> {
    syncing ??= send(url, condominiumId).finally(() => {
        syncing = null;
    });

    return syncing;
}

async function send(url: string, condominiumId: number): Promise<SyncOutcome> {
    const items = (await pending(condominiumId)).slice(0, 200);

    if (items.length === 0) {
        return { ok: true, sent: 0, rejected: 0, warnings: [] };
    }

    const entries = items.filter(
        (item): item is QueuedEntry => item.kind === 'entry',
    );
    const exits = items.filter(
        (item): item is QueuedExit => item.kind === 'exit',
    );
    let response: Response;

    try {
        response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrf(),
            },
            body: JSON.stringify({
                visits: entries.map((entry) => ({
                    client_uuid: entry.client_uuid,
                    type: entry.type,
                    document: entry.document,
                    name: entry.name,
                    plate: entry.plate,
                    unit_id: entry.unit_id,
                    access_point_id: entry.access_point_id,
                    notes: entry.notes,
                    invitation: entry.invitation,
                    entered_at: entry.entered_at,
                })),
                exits: exits.map((exit) => ({
                    client_uuid: exit.client_uuid,
                    exited_at: exit.exited_at,
                })),
            }),
        });
    } catch {
        return { ok: false, reason: 'network' };
    }

    // Sesión vencida o sin permiso: la cola queda intacta para cuando vuelva a entrar.
    if ([401, 403, 419].includes(response.status)) {
        return { ok: false, reason: 'session' };
    }

    if (!response.ok) {
        return { ok: false, reason: 'server' };
    }

    const body = (await response.json()) as {
        visits: SyncResult[];
        exits: SyncResult[];
    };
    const failed: RejectedItem[] = [];
    const warnings: string[] = [];
    const answer = (list: QueuedItem[], results: SyncResult[]) =>
        list.forEach((item, index) => {
            const result = results[index];

            if (result?.status === 'rejected') {
                failed.push({
                    key: item.key,
                    condominium_id: item.condominium_id,
                    kind: item.kind,
                    who: who(item),
                    at:
                        item.kind === 'entry'
                            ? item.entered_at
                            : item.exited_at,
                    reasons: Object.values(result.errors ?? {}).flat(),
                });
            }

            result?.warnings?.forEach((warning) =>
                warnings.push(`${who(item) ?? 'Visita'}: ${warning.message}`),
            );
        });
    answer(entries, body.visits ?? []);
    answer(exits, body.exits ?? []);

    const db = await open();

    try {
        await new Promise<void>((resolve, reject) => {
            const transaction = db.transaction([QUEUE, REJECTED], 'readwrite');
            items.forEach((item) =>
                transaction.objectStore(QUEUE).delete(item.key),
            );
            failed.forEach((item) =>
                transaction.objectStore(REJECTED).put(item),
            );
            transaction.oncomplete = () => resolve();
            transaction.onerror = () => reject(transaction.error);
        });
    } finally {
        db.close();
    }

    changed();

    return {
        ok: true,
        sent: items.length,
        rejected: failed.length,
        warnings,
    };
}

/** Baja el paquete y lo guarda. Sin red o sin permiso deja el que había. */
export async function refreshPackage(
    url: string,
    condominiumId: number,
): Promise<OfflinePackage | null> {
    try {
        const response = await fetch(url, {
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (!response.ok) {
            return null;
        }

        const { data } = (await response.json()) as {
            data: Omit<OfflinePackage, 'condominium_id' | 'timezone'> & {
                condominium: { id: number; timezone: string };
            };
        };

        // Si en otra pestaña cambiaron de condominio, el paquete no es de este.
        if (data.condominium.id !== condominiumId) {
            return null;
        }

        const saved: OfflinePackage = {
            condominium_id: condominiumId,
            generated_at: data.generated_at,
            expires_at: data.expires_at,
            timezone: data.condominium.timezone,
            units: data.units,
            restricted: data.restricted,
            frequent: data.frequent,
            invitations: data.invitations,
        };
        await run(PACKAGE, 'readwrite', (store) => {
            store.put(saved);
        });

        return saved;
    } catch {
        return null;
    }
}

export async function loadPackage(
    condominiumId: number,
): Promise<OfflinePackage | null> {
    return (
        ((await run<OfflinePackage>(PACKAGE, 'readonly', (store) =>
            store.get(condominiumId),
        )) as OfflinePackage | undefined) ?? null
    );
}

/** Pide al service worker que guarde (o renueve) la copia de la portería para abrirla sin red. */
export function keepGateOffline(): void {
    navigator.serviceWorker?.controller?.postMessage({ type: 'cache-gate' });
}

/** Al cerrar sesión: la cola, los rechazos y la copia de la portería. */
export async function clearOfflineGate(): Promise<void> {
    navigator.serviceWorker?.controller?.postMessage({ type: 'clear-gate' });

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
