import { Head, router, useForm, usePoll } from '@inertiajs/react';
import { Flame, HeartPulse, ShieldAlert, Siren } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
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
import { cancel, index, store } from '@/routes/condominium/alarm';
import type { Alarm, Option } from '@/types';

const ICONS: Record<string, typeof Siren> = {
    security: ShieldAlert,
    medical: HeartPulse,
    fire: Flame,
    other: Siren,
};

/**
 * AL1 (ACC-18): la alarma del residente. Elegir qué pasa abre la confirmación; recién ahí se envía.
 * Con una abierta, se ve si portería la tomó (se actualiza sola).
 */
export default function AlarmIndex({
    types,
    units,
    alarms,
    note_max,
}: {
    types: Option[];
    units: Option[];
    alarms: Alarm[];
    note_max: number;
}) {
    const { timezone } = useTenant();
    const [chosen, setChosen] = useState<Option | null>(null);
    const open = alarms.find((alarm) => alarm.is_open);
    const watching = open !== undefined;
    const { start, stop } = usePoll(
        10000,
        { only: ['alarms'] },
        { autoStart: false },
    );

    // Con una abierta, se mira cada 10 segundos si portería la tomó.
    useEffect(() => {
        if (watching) {
            start();
        } else {
            stop();
        }
    }, [watching, start, stop]);

    return (
        <>
            <Head title="Alarma" />

            <div className="max-w-3xl space-y-8 p-4">
                <Heading
                    title="Alarma"
                    description="Avisá a portería y a la administración de una emergencia. Les llega al instante, aunque tengan los avisos apagados."
                />

                {open ? (
                    <OpenAlarm alarm={open} timezone={timezone} />
                ) : (
                    <div className="grid gap-3 sm:grid-cols-2">
                        {types.map((type) => {
                            const Icon = ICONS[type.value] ?? Siren;

                            return (
                                <button
                                    key={type.value}
                                    type="button"
                                    data-alarm-type={type.value}
                                    onClick={() => setChosen(type)}
                                    className="flex min-h-24 items-center gap-4 rounded-xl border-2 border-destructive/40 bg-destructive/5 p-4 text-left text-lg font-semibold text-destructive transition hover:bg-destructive/10 focus-visible:ring-[3px] focus-visible:ring-destructive/40 focus-visible:outline-none"
                                >
                                    <Icon className="size-8 shrink-0" />
                                    {type.label}
                                </button>
                            );
                        })}
                    </div>
                )}

                <Confirm
                    type={chosen}
                    units={units}
                    noteMax={note_max}
                    onClose={() => setChosen(null)}
                />

                {alarms.length > 0 && (
                    <section className="space-y-3">
                        <h2 className="text-base font-medium">
                            Mis últimas alarmas
                        </h2>
                        <ul className="divide-y rounded-lg border">
                            {alarms.map((alarm) => (
                                <li
                                    key={alarm.id}
                                    className="flex items-start justify-between gap-2 p-3"
                                >
                                    <div>
                                        <p className="font-medium">
                                            {alarm.type_label}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {[
                                                formatDateTime(
                                                    alarm.created_at,
                                                    timezone,
                                                ),
                                                alarm.unit,
                                                alarm.resolution,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </p>
                                    </div>
                                    <Badge variant="outline">
                                        {alarm.status_label}
                                    </Badge>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}

function OpenAlarm({ alarm, timezone }: { alarm: Alarm; timezone: string }) {
    return (
        <section
            data-open-alarm
            className="space-y-3 rounded-xl border-2 border-destructive bg-destructive/5 p-4"
        >
            <p className="text-lg font-semibold text-destructive">
                Alarma enviada: {alarm.type_label}
            </p>
            <p>
                {alarm.status === 'active'
                    ? `Enviada a las ${formatTime(alarm.created_at, timezone)}. Portería y la administración tienen el aviso; todavía nadie la tomó.`
                    : `${alarm.attendant ?? 'Portería'} la tomó a las ${formatTime(alarm.attended_at, timezone)}.`}
            </p>
            {alarm.note && (
                <p className="text-sm text-muted-foreground">
                    Tu nota: {alarm.note}
                </p>
            )}
            <Button
                variant="outline"
                onClick={() => {
                    if (
                        confirm(
                            '¿Avisar que fue sin querer? Portería y la administración se enteran.',
                        )
                    ) {
                        router.post(cancel(alarm.id).url);
                    }
                }}
            >
                Fue sin querer
            </Button>
        </section>
    );
}

function Confirm({
    type,
    units,
    noteMax,
    onClose,
}: {
    type: Option | null;
    units: Option[];
    noteMax: number;
    onClose: () => void;
}) {
    const form = useForm({
        type: '',
        unit_id: units.length === 1 ? units[0].value : '',
        note: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, type: type?.value ?? '' }));
        form.post(store().url, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('note');
                onClose();
            },
        });
    };

    return (
        <Dialog
            open={type !== null}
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
                        <DialogTitle>¿Activar la alarma?</DialogTitle>
                        <DialogDescription>
                            {type?.label}: le llega ya a portería y a la
                            administración.
                        </DialogDescription>
                    </DialogHeader>

                    {units.length > 1 && (
                        <Field
                            id="unit_id"
                            label="Vivienda"
                            error={form.errors.unit_id}
                        >
                            <NativeSelect
                                id="unit_id"
                                value={form.data.unit_id}
                                onChange={(event) =>
                                    form.setData('unit_id', event.target.value)
                                }
                                required
                            >
                                <option value="">Elegí una</option>
                                {units.map((unit) => (
                                    <option key={unit.value} value={unit.value}>
                                        {unit.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    )}

                    <Field
                        id="note"
                        label="Nota (opcional)"
                        error={form.errors.note}
                        hint="Por ejemplo: «hay alguien en el techo» o «mi papá se descompuso»."
                    >
                        <textarea
                            id="note"
                            value={form.data.note}
                            onChange={(event) =>
                                form.setData('note', event.target.value)
                            }
                            rows={2}
                            maxLength={noteMax}
                            className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                        />
                    </Field>

                    {form.errors.type && (
                        <p className="text-sm text-destructive">
                            {form.errors.type}
                        </p>
                    )}

                    <DialogFooter className="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                        >
                            No, volver
                        </Button>
                        <Button
                            type="submit"
                            variant="destructive"
                            size="lg"
                            disabled={form.processing}
                        >
                            Activar alarma
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

AlarmIndex.layout = {
    breadcrumbs: [{ title: 'Alarma', href: index() }],
};
