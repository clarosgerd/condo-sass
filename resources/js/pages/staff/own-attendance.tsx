import { Head, router, usePage } from '@inertiajs/react';
import { ScanLine } from 'lucide-react';
import { useCallback, useRef, useState } from 'react';
import { Camera } from '@/components/access/invitation-scanner';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { formatDateTime } from '@/lib/format';
import { uuidv7 } from '@/lib/offline-gate';
import { index, store } from '@/routes/staff/own';

type Shift = {
    id: number;
    condominium: string;
    starts_at: string;
    ends_at: string;
    overnight: boolean;
};

type Mark = {
    id: number;
    condominium: string;
    kind: 'in' | 'out';
    kind_label: string;
    marked_at: string;
    method_label: string;
    voided: boolean;
};

const KIND_LABEL = { in: 'Marcar entrada', out: 'Marcar salida' } as const;

/**
 * PE3 (PER-06): la persona del personal ve sus turnos de hoy y sus marcas, y marca la suya escaneando el
 * QR del condominio (D-05: así se sabe que está ahí, sin pedir ubicación).
 */
export default function OwnAttendance({
    shifts,
    marks,
    suggested,
}: {
    shifts: Shift[];
    marks: Mark[];
    suggested: 'in' | 'out';
}) {
    const { errors } = usePage().props as {
        errors: Record<string, string | undefined>;
    };
    const [kind, setKind] = useState<'in' | 'out' | null>(null);
    const [sending, setSending] = useState(false);
    const sent = useRef<string | null>(null);

    const read = useCallback(
        (code: string) => {
            if (kind === null || sending || sent.current === code) {
                return;
            }

            sent.current = code;
            setSending(true);
            router.post(
                store().url,
                { code, kind, client_uuid: uuidv7() },
                {
                    preserveScroll: true,
                    onSuccess: () => setKind(null),
                    onFinish: () => setSending(false),
                },
            );
        },
        [kind, sending],
    );

    return (
        <>
            <Head title="Mi asistencia" />

            <div className="mx-auto w-full max-w-2xl space-y-8 p-4">
                <Heading
                    title="Mi asistencia"
                    description="Para marcar, escaneá el QR del condominio que está en portería."
                />

                <div className="grid grid-cols-2 gap-2">
                    {(['in', 'out'] as const).map((option) => (
                        <Button
                            key={option}
                            type="button"
                            variant={
                                option === suggested ? 'default' : 'outline'
                            }
                            className="h-14 text-base"
                            onClick={() => {
                                sent.current = null;
                                setKind(option);
                            }}
                            data-mark-own={option}
                        >
                            <ScanLine className="size-5" />
                            {KIND_LABEL[option]}
                        </Button>
                    ))}
                </div>
                <InputError message={kind === null ? errors.code : undefined} />

                <section className="space-y-3">
                    <h2 className="font-medium">Hoy</h2>
                    {shifts.length === 0 ? (
                        <p className="rounded-lg border p-6 text-sm text-muted-foreground">
                            Hoy no tenés turnos.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border text-sm">
                            {shifts.map((shift) => (
                                <li
                                    key={shift.id}
                                    className="flex justify-between gap-3 px-4 py-3"
                                >
                                    <span className="font-medium">
                                        {shift.condominium}
                                    </span>
                                    <span className="tabular-nums">
                                        {shift.starts_at} a {shift.ends_at}
                                        {shift.overnight && ' (+1)'}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="space-y-3">
                    <h2 className="font-medium">Mis marcas</h2>
                    {marks.length === 0 ? (
                        <p className="rounded-lg border p-6 text-sm text-muted-foreground">
                            Todavía no marcaste.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border text-sm">
                            {marks.map((mark) => (
                                <li
                                    key={mark.id}
                                    className="flex flex-wrap items-center justify-between gap-2 px-4 py-3"
                                    data-own-mark
                                >
                                    <span
                                        className={
                                            mark.voided
                                                ? 'text-muted-foreground line-through'
                                                : ''
                                        }
                                    >
                                        <span className="font-medium">
                                            {mark.kind_label}
                                        </span>{' '}
                                        · {mark.condominium}
                                        <span className="text-muted-foreground">
                                            {' '}
                                            · {mark.method_label}
                                        </span>
                                    </span>
                                    <span className="flex items-center gap-2 text-muted-foreground tabular-nums">
                                        {mark.voided && (
                                            <Badge variant="outline">
                                                Anulada
                                            </Badge>
                                        )}
                                        {formatDateTime(mark.marked_at)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>

            <Dialog
                open={kind !== null}
                onOpenChange={(open) => !open && setKind(null)}
            >
                <DialogContent className="max-h-[90svh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>
                            {kind ? KIND_LABEL[kind] : ''}
                        </DialogTitle>
                        <DialogDescription>
                            Apuntá al QR del condominio que está en portería.
                        </DialogDescription>
                    </DialogHeader>
                    {kind !== null && <Camera onRead={read} />}
                    {sending && (
                        <p className="text-sm text-muted-foreground">
                            Marcando…
                        </p>
                    )}
                    <InputError
                        message={
                            errors.code ??
                            errors.staff_member_id ??
                            errors.marked_at
                        }
                    />
                </DialogContent>
            </Dialog>
        </>
    );
}

OwnAttendance.layout = {
    breadcrumbs: [{ title: 'Mi asistencia', href: index() }],
};
