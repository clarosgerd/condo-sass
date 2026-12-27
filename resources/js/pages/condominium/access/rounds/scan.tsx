import { Head } from '@inertiajs/react';
import { CheckCircle2, Circle, CloudOff } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { Camera } from '@/components/access/invitation-scanner';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatTime } from '@/lib/format';
import { xsrfHeaders } from '@/lib/offline-staff';
import { desk, scan as scanPage } from '@/routes/condominium/access/rounds';
import { store as storeScans } from '@/routes/condominium/access/rounds/scans';

type Checkpoint = {
    id: number;
    name: string;
    hint: string | null;
    token: string;
};

type CurrentRound = {
    schedule: string;
    start: string;
    end: string;
    checkpoints: { id: number; name: string; done: boolean }[];
};

type Desk = { checkpoints: Checkpoint[]; current: CurrentRound[] };

type QueuedScan = {
    client_uuid: string;
    token: string;
    scanned_at: string;
    latitude?: number;
    longitude?: number;
    accuracy?: number;
    name: string;
};

const PREFIX = 'RONDA:';
const queueKey = (condominiumId: number) =>
    `rondas.pendientes.${condominiumId}`;

const tokenOf = (text: string) => {
    const read = text.trim();

    return (
        read.toUpperCase().startsWith(PREFIX) ? read.slice(PREFIX.length) : read
    ).toLowerCase();
};

function readQueue(condominiumId: number): QueuedScan[] {
    try {
        return JSON.parse(
            localStorage.getItem(queueKey(condominiumId)) ?? '[]',
        ) as QueuedScan[];
    } catch {
        return [];
    }
}

function writeQueue(condominiumId: number, queue: QueuedScan[]) {
    localStorage.setItem(queueKey(condominiumId), JSON.stringify(queue));
}

/** El GPS, si el teléfono lo da en pocos segundos; si no, la pasada vale igual. */
function position(): Promise<GeolocationCoordinates | null> {
    if (!('geolocation' in navigator)) {
        return Promise.resolve(null);
    }

    return new Promise((resolve) =>
        navigator.geolocation.getCurrentPosition(
            (found) => resolve(found.coords),
            () => resolve(null),
            { enableHighAccuracy: true, timeout: 5000, maximumAge: 30000 },
        ),
    );
}

/**
 * RD1 (ACC-17): el guardia escanea el QR de cada punto de la ronda. Se anota la hora y, si el
 * teléfono lo da, el GPS. Sin conexión la pasada queda en el teléfono y se manda sola al volver.
 */
export default function RoundScan(initial: Desk) {
    const { tenant, timezone } = useTenant();
    const condominiumId = tenant?.id ?? 0;
    const [board, setBoard] = useState<Desk>(initial);
    const [queue, setQueue] = useState<QueuedScan[]>(() =>
        readQueue(condominiumId),
    );
    const [code, setCode] = useState('');
    const last = useRef<{ token: string; at: number } | null>(null);
    const sending = useRef(false);

    const refresh = useCallback(async () => {
        try {
            const response = await fetch(desk().url, {
                headers: { Accept: 'application/json' },
            });

            if (response.ok) {
                setBoard((await response.json()) as Desk);
            }
        } catch {
            // Sin conexión: queda lo último que se vio.
        }
    }, []);

    const flush = useCallback(async () => {
        const pending = readQueue(condominiumId);

        if (pending.length === 0 || sending.current) {
            return;
        }

        sending.current = true;

        try {
            const response = await fetch(storeScans().url, {
                method: 'POST',
                headers: xsrfHeaders(),
                body: JSON.stringify({
                    scans: pending.map((item) => ({
                        client_uuid: item.client_uuid,
                        token: item.token,
                        scanned_at: item.scanned_at,
                        latitude: item.latitude,
                        longitude: item.longitude,
                        accuracy: item.accuracy,
                    })),
                }),
            });

            if (!response.ok) {
                return;
            }

            const body = (await response.json()) as {
                scans: { client_uuid: string; status: string }[];
            };
            const done = new Set(body.scans.map((item) => item.client_uuid));
            body.scans
                .filter((item) => item.status === 'unknown')
                .forEach(() =>
                    toast.error('Un QR no es de un punto activo: no se anotó.'),
                );
            const left = readQueue(condominiumId).filter(
                (item) => !done.has(item.client_uuid),
            );
            writeQueue(condominiumId, left);
            setQueue(left);
            await refresh();
        } catch {
            // Sin conexión: se reintenta.
        } finally {
            sending.current = false;
        }
    }, [condominiumId, refresh]);

    useEffect(() => {
        void flush();
        const timer = window.setInterval(() => void flush(), 20000);
        window.addEventListener('online', flush);

        return () => {
            window.clearInterval(timer);
            window.removeEventListener('online', flush);
        };
    }, [flush]);

    const record = async (text: string) => {
        const token = tokenOf(text);
        const now = Date.now();

        // La cámara lee el mismo QR varias veces seguidas: una sola pasada.
        if (last.current?.token === token && now - last.current.at < 10000) {
            return;
        }

        last.current = { token, at: now };
        const checkpoint = board.checkpoints.find(
            (item) => item.token === token,
        );

        if (!checkpoint) {
            toast.error('Ese QR no es de un punto de ronda.');

            return;
        }

        const coords = await position();
        const item: QueuedScan = {
            client_uuid: crypto.randomUUID(),
            token,
            scanned_at: new Date(now).toISOString(),
            name: checkpoint.name,
            ...(coords
                ? {
                      latitude: coords.latitude,
                      longitude: coords.longitude,
                      accuracy: coords.accuracy,
                  }
                : {}),
        };
        const next = [...readQueue(condominiumId), item];
        writeQueue(condominiumId, next);
        setQueue(next);
        // Se marca enseguida, aunque no haya conexión.
        setBoard((current) => ({
            ...current,
            current: current.current.map((round) => ({
                ...round,
                checkpoints: round.checkpoints.map((point) =>
                    point.id === checkpoint.id
                        ? { ...point, done: true }
                        : point,
                ),
            })),
        }));
        toast.success(`Pasaste por ${checkpoint.name}.`);
        void flush();
    };

    return (
        <>
            <Head title="Hacer ronda" />

            <div className="max-w-xl space-y-6 p-4">
                <Heading
                    title="Hacer ronda"
                    description="Escaneá el QR de cada punto al pasar. Sin conexión también: se manda solo cuando vuelve."
                />

                <Camera onRead={(text) => void record(text)} />

                <form
                    className="flex gap-2"
                    onSubmit={(event) => {
                        event.preventDefault();

                        if (code.trim() !== '') {
                            void record(code);
                            setCode('');
                        }
                    }}
                >
                    <Input
                        value={code}
                        onChange={(event) => setCode(event.target.value)}
                        placeholder="O escribí el código del cartel"
                        aria-label="Código del punto"
                    />
                    <Button type="submit" variant="outline">
                        Anotar
                    </Button>
                </form>

                {queue.length > 0 && (
                    <p className="flex items-center gap-2 rounded-md border bg-muted/40 p-3 text-sm">
                        <CloudOff className="size-4" />
                        {queue.length === 1
                            ? '1 pasada esperando conexión.'
                            : `${queue.length} pasadas esperando conexión.`}
                    </p>
                )}

                {board.current.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Ahora no hay rondas programadas. Las pasadas se anotan
                        igual.
                    </p>
                ) : (
                    board.current.map((round) => (
                        <section
                            key={`${round.schedule}-${round.start}`}
                            className="space-y-2 rounded-lg border p-4"
                        >
                            <h2 className="font-medium">
                                {round.schedule} ·{' '}
                                {formatTime(round.start, timezone)}–
                                {formatTime(round.end, timezone)}
                            </h2>
                            <ul className="space-y-1 text-sm">
                                {round.checkpoints.map((point) => (
                                    <li
                                        key={point.id}
                                        className="flex items-center gap-2"
                                    >
                                        {point.done ? (
                                            <CheckCircle2 className="size-4 text-green-600" />
                                        ) : (
                                            <Circle className="size-4 text-muted-foreground" />
                                        )}
                                        {point.name}
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ))
                )}
            </div>
        </>
    );
}

RoundScan.layout = {
    breadcrumbs: [{ title: 'Hacer ronda', href: scanPage() }],
};
