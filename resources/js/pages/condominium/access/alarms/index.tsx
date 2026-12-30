import { Head, Link, router, useForm, usePoll } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime, formatTime } from '@/lib/format';
import { attend, close, index } from '@/routes/condominium/access/alarms';
import type { Alarm, Paginated } from '@/types';

/**
 * AL1 (ACC-18): las alarmas para portería y la administración. Las abiertas arriba; se actualiza
 * sola cada 15 segundos. El directorio solo mira el historial.
 */
export default function AlarmsIndex({
    open,
    history,
    can,
}: {
    open: Alarm[];
    history: Paginated<Alarm>;
    can: { respond: boolean };
}) {
    const { timezone } = useTenant();
    const [closing, setClosing] = useState<Alarm | null>(null);
    usePoll(15000, { only: ['open', 'history'] });

    return (
        <>
            <Head title="Alarmas" />

            <div className="max-w-4xl space-y-8 p-4">
                <Heading
                    title="Alarmas"
                    description="Las que activan los residentes. Tomala para que sepan que va alguien, y cerrala con lo que pasó."
                />

                <section className="space-y-3">
                    <h2 className="text-base font-medium">Abiertas</h2>
                    {open.length === 0 ? (
                        <p className="text-muted-foreground">
                            No hay alarmas abiertas.
                        </p>
                    ) : (
                        <ul className="space-y-3">
                            {open.map((alarm) => (
                                <li
                                    key={alarm.id}
                                    data-alarm={alarm.status}
                                    className={`space-y-2 rounded-xl border-2 p-4 ${alarm.status === 'active' ? 'border-destructive bg-destructive/5' : 'border-amber-400 bg-amber-50 dark:bg-amber-950/30'}`}
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div>
                                            <p className="text-lg font-semibold">
                                                {alarm.type_label} ·{' '}
                                                {alarm.unit ?? 'Sin vivienda'}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                {[
                                                    alarm.user,
                                                    `activada a las ${formatTime(alarm.created_at, timezone)}`,
                                                    alarm.status === 'attended'
                                                        ? `la tomó ${alarm.attendant ?? '—'} a las ${formatTime(alarm.attended_at, timezone)}`
                                                        : null,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </p>
                                        </div>
                                        <Badge
                                            variant={
                                                alarm.status === 'active'
                                                    ? 'destructive'
                                                    : 'outline'
                                            }
                                        >
                                            {alarm.status_label}
                                        </Badge>
                                    </div>
                                    {alarm.note && <p>{alarm.note}</p>}
                                    {can.respond && (
                                        <div className="flex flex-wrap gap-2">
                                            {alarm.status === 'active' && (
                                                <Button
                                                    variant="destructive"
                                                    onClick={() =>
                                                        router.post(
                                                            attend(alarm.id)
                                                                .url,
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    La tomo
                                                </Button>
                                            )}
                                            <Button
                                                variant="outline"
                                                onClick={() =>
                                                    setClosing(alarm)
                                                }
                                            >
                                                Cerrar
                                            </Button>
                                        </div>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="space-y-3">
                    <h2 className="text-base font-medium">Historial</h2>
                    {history.data.length === 0 ? (
                        <p className="text-muted-foreground">
                            Todavía no hubo alarmas.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border">
                            {history.data.map((alarm) => (
                                <li
                                    key={alarm.id}
                                    className="flex items-start justify-between gap-2 p-3"
                                >
                                    <div>
                                        <p className="font-medium">
                                            {alarm.type_label} ·{' '}
                                            {alarm.unit ?? 'Sin vivienda'}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {[
                                                formatDateTime(
                                                    alarm.created_at,
                                                    timezone,
                                                ),
                                                alarm.user,
                                                alarm.closer
                                                    ? `cerró ${alarm.closer}`
                                                    : null,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </p>
                                        {alarm.resolution && (
                                            <p className="text-sm">
                                                {alarm.resolution}
                                            </p>
                                        )}
                                    </div>
                                    <Badge variant="outline">
                                        {alarm.status_label}
                                    </Badge>
                                </li>
                            ))}
                        </ul>
                    )}
                    {history.last_page > 1 && (
                        <div className="flex justify-between">
                            {history.prev_page_url ? (
                                <Button variant="outline" size="sm" asChild>
                                    <Link
                                        href={history.prev_page_url}
                                        preserveScroll
                                    >
                                        Anteriores
                                    </Link>
                                </Button>
                            ) : (
                                <span />
                            )}
                            {history.next_page_url && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link
                                        href={history.next_page_url}
                                        preserveScroll
                                    >
                                        Más viejas
                                    </Link>
                                </Button>
                            )}
                        </div>
                    )}
                </section>
            </div>

            <CloseDialog alarm={closing} onClose={() => setClosing(null)} />
        </>
    );
}

function CloseDialog({
    alarm,
    onClose,
}: {
    alarm: Alarm | null;
    onClose: () => void;
}) {
    const form = useForm({ resolution: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (alarm === null) {
            return;
        }

        form.post(close(alarm.id).url, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onClose();
            },
        });
    };

    return (
        <Dialog
            open={alarm !== null}
            onOpenChange={(next) => {
                if (!next) {
                    form.clearErrors();
                    onClose();
                }
            }}
        >
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Cerrar la alarma</DialogTitle>
                        <DialogDescription>
                            {alarm?.type_label} ·{' '}
                            {alarm?.unit ?? 'Sin vivienda'}. Quien la activó ve
                            lo que anotes.
                        </DialogDescription>
                    </DialogHeader>
                    <Field
                        id="resolution"
                        label="Qué pasó"
                        error={form.errors.resolution}
                    >
                        <textarea
                            id="resolution"
                            value={form.data.resolution}
                            onChange={(event) =>
                                form.setData('resolution', event.target.value)
                            }
                            rows={3}
                            maxLength={500}
                            required
                            className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                        />
                    </Field>
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            Cerrar alarma
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

AlarmsIndex.layout = {
    breadcrumbs: [{ title: 'Alarmas', href: index() }],
};
