import { IdCard, UserRound } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { Camera } from '@/components/access/invitation-scanner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { formatTime } from '@/lib/format';
import { uuidv7 } from '@/lib/offline-gate';
import { sha256 } from '@/lib/offline-lookup';
import {
    STAFF_CHANGED,
    pendingMarks,
    queueMark,
    refreshPackage,
    syncMarks,
    xsrfHeaders,
} from '@/lib/offline-staff';
import type { GateStaff, QueuedMark, StaffPackage } from '@/lib/offline-staff';
import {
    lookup,
    photo as photoUrl,
    store,
} from '@/routes/condominium/staff/gate';

const TOKEN = /^condo-personal:([A-Za-z0-9_-]{43})$/;
const KIND_LABEL = { in: 'Entrada', out: 'Salida' } as const;

type Found = GateStaff & { offline: boolean };

/** Sin red, por el paquete del día y lo que está en la cola. */
async function findOffline(
    presented: string,
    pkg: StaffPackage | null,
    queued: QueuedMark[],
): Promise<Found | string> {
    const token = TOKEN.exec(presented.trim())?.[1];

    if (!token) {
        return 'Eso no es una credencial del personal.';
    }

    const hash = await sha256(token);

    if (hash === null) {
        return 'Sin conexión segura (HTTPS) no se puede leer la credencial.';
    }

    const member = pkg?.staff.find((row) => row.credential_hash === hash);

    if (!member) {
        return 'No está en el personal de hoy guardado en el teléfono.';
    }

    const last = queued
        .filter((mark) => mark.staff_member_id === member.id)
        .at(-1);

    return {
        ...member,
        last_kind: last?.kind ?? member.last_kind,
        offline: true,
    };
}

async function findOnline(presented: string): Promise<Found | string | null> {
    if (!navigator.onLine) {
        return null;
    }

    try {
        const response = await fetch(lookup().url, {
            method: 'POST',
            headers: xsrfHeaders(),
            body: JSON.stringify({ credential: presented }),
        });
        const body = (await response.json().catch(() => null)) as {
            member?: GateStaff;
            errors?: { credential?: string[] };
        } | null;

        if (response.ok && body?.member) {
            return { ...body.member, offline: false };
        }

        if (response.status === 401 || response.status === 419) {
            return 'La sesión venció. Volvé a cargar la página.';
        }

        if (response.status >= 500) {
            return null;
        }

        return (
            body?.errors?.credential?.[0] ?? 'No pudimos leer la credencial.'
        );
    } catch {
        return null;
    }
}

/**
 * PE3 (PER-05): portería escanea la credencial del personal y marca su entrada o salida. Sin conexión
 * la reconoce con el paquete del día y deja la marca en la cola, que se manda al volver la señal.
 */
export function StaffGate({ condominiumId }: { condominiumId: number }) {
    const [open, setOpen] = useState(false);
    const [found, setFound] = useState<Found | null>(null);
    const [error, setError] = useState<string>();
    const [saving, setSaving] = useState(false);
    const [pkg, setPkg] = useState<StaffPackage | null>(null);
    const [queued, setQueued] = useState<QueuedMark[]>([]);
    const busy = useRef(false);
    const syncing = useRef(false);
    const rejected = useRef<string | null>(null);

    const reload = useCallback(async () => {
        setQueued(await pendingMarks(condominiumId).catch(() => []));
    }, [condominiumId]);

    const flush = useCallback(async () => {
        // El evento `online` y el arranque pueden llegar juntos: un envío a la vez.
        if (syncing.current) {
            return;
        }

        syncing.current = true;
        const outcome = await syncMarks(condominiumId).catch(() => null);
        syncing.current = false;

        if (outcome && outcome.sent > 0) {
            toast.success(
                outcome.sent === 1
                    ? 'Se envió 1 marca del personal.'
                    : `Se enviaron ${outcome.sent} marcas del personal.`,
            );
        }

        outcome?.rejected.forEach((item) =>
            toast.error(
                `No se guardó la marca de ${item.name}: ${item.reasons.join(' ')}`,
            ),
        );
    }, [condominiumId]);

    useEffect(() => {
        void refreshPackage(condominiumId)
            .then(setPkg)
            .catch(() => null);
        void reload();
        void flush();

        const online = () => {
            void flush();
            void refreshPackage(condominiumId)
                .then(setPkg)
                .catch(() => null);
        };
        const changed = () => void reload();
        window.addEventListener('online', online);
        window.addEventListener(STAFF_CHANGED, changed);

        return () => {
            window.removeEventListener('online', online);
            window.removeEventListener(STAFF_CHANGED, changed);
        };
    }, [condominiumId, flush, reload]);

    const read = useCallback(
        async (presented: string) => {
            if (busy.current || rejected.current === presented) {
                return;
            }

            busy.current = true;
            const result =
                (await findOnline(presented)) ??
                (await findOffline(presented, pkg, queued));
            busy.current = false;

            if (typeof result === 'string') {
                rejected.current = presented;
                setError(result);
            } else {
                setError(undefined);
                setFound(result);
            }
        },
        [pkg, queued],
    );

    const close = () => {
        setOpen(false);
        setFound(null);
        setError(undefined);
        rejected.current = null;
    };

    const mark = async (kind: 'in' | 'out') => {
        if (!found) {
            return;
        }

        const uuid = uuidv7();
        const queue = async () => {
            await queueMark({
                client_uuid: uuid,
                condominium_id: condominiumId,
                staff_member_id: found.id,
                kind,
                marked_at: new Date().toISOString(),
                name: found.name,
            });
            toast.success(
                `${KIND_LABEL[kind]} de ${found.name} guardada en el teléfono. Se envía al volver la conexión.`,
            );
        };

        setSaving(true);

        try {
            if (!navigator.onLine) {
                await queue();
            } else {
                const response = await fetch(store().url, {
                    method: 'POST',
                    headers: xsrfHeaders(),
                    body: JSON.stringify({
                        staff_member_id: found.id,
                        kind,
                        client_uuid: uuid,
                    }),
                }).catch(() => null);

                if (response === null || response.status >= 500) {
                    await queue();
                } else if (!response.ok) {
                    const body = (await response.json().catch(() => null)) as {
                        errors?: Record<string, string[]>;
                    } | null;
                    setError(
                        Object.values(body?.errors ?? {}).flat()[0] ??
                            'No se pudo guardar la marca.',
                    );

                    return;
                } else {
                    const body = (await response.json()) as {
                        marked_at: string;
                    };
                    toast.success(
                        `${KIND_LABEL[kind]} de ${found.name} a las ${formatTime(body.marked_at)}.`,
                    );
                }
            }

            close();
        } finally {
            setSaving(false);
        }
    };

    const suggested = found?.last_kind === 'in' ? 'out' : 'in';

    return (
        <>
            <Button
                type="button"
                variant="outline"
                className="h-12 w-full text-base"
                onClick={() => setOpen(true)}
                data-staff-gate
            >
                <IdCard className="size-5" />
                Personal: entrada o salida
                {queued.length > 0 && (
                    <span className="text-sm text-muted-foreground">
                        ({queued.length} sin enviar)
                    </span>
                )}
            </Button>

            <Dialog
                open={open}
                onOpenChange={(next) => (next ? setOpen(true) : close())}
            >
                <DialogContent className="max-h-[90svh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>Credencial del personal</DialogTitle>
                        <DialogDescription>
                            Apuntá al QR de la credencial.
                        </DialogDescription>
                    </DialogHeader>

                    {found === null ? (
                        <Camera onRead={read} />
                    ) : (
                        <div
                            className="space-y-4"
                            data-staff-found={found.name}
                        >
                            <div className="flex items-center gap-3">
                                {found.photo && !found.offline ? (
                                    <img
                                        src={photoUrl(found.id).url}
                                        alt={`Foto de ${found.name}`}
                                        className="size-20 rounded-full object-cover"
                                    />
                                ) : (
                                    <span className="flex size-20 items-center justify-center rounded-full bg-muted text-muted-foreground">
                                        <UserRound />
                                    </span>
                                )}
                                <div className="space-y-1 text-sm">
                                    <p className="text-base font-semibold">
                                        {found.name}
                                    </p>
                                    <p className="text-muted-foreground">
                                        {found.position_label}
                                    </p>
                                    <p>
                                        {found.expected.length > 0
                                            ? `Turno de hoy: ${found.expected.join(', ')}`
                                            : 'Hoy no tiene turno acá.'}
                                    </p>
                                    {found.offline && (
                                        <p className="text-muted-foreground">
                                            Sin conexión: reconocida con lo
                                            guardado.
                                        </p>
                                    )}
                                </div>
                            </div>
                            <div className="grid grid-cols-2 gap-2">
                                {(['in', 'out'] as const).map((kind) => (
                                    <Button
                                        key={kind}
                                        type="button"
                                        variant={
                                            kind === suggested
                                                ? 'default'
                                                : 'outline'
                                        }
                                        disabled={saving}
                                        className="h-12 text-base"
                                        onClick={() => void mark(kind)}
                                    >
                                        {KIND_LABEL[kind]}
                                    </Button>
                                ))}
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                className="w-full"
                                onClick={() => {
                                    setFound(null);
                                    rejected.current = null;
                                }}
                            >
                                Leer otra
                            </Button>
                        </div>
                    )}

                    <InputError message={error} />
                </DialogContent>
            </Dialog>
        </>
    );
}
