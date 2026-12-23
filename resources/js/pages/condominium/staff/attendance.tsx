import { Head, Link, router, useForm } from '@inertiajs/react';
import { BarChart3, ChevronLeft, ChevronRight, QrCode } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate, formatTime } from '@/lib/format';
import { formatWorked } from '@/lib/staff';
import {
    attendance,
    index,
    report,
    siteCode,
} from '@/routes/condominium/staff';
import {
    store,
    voidMethod as voidMark,
} from '@/routes/condominium/staff/attendance';

type Row = {
    key: string;
    member_id: number;
    name: string;
    position_label: string;
    starts_at: string;
    ends_at: string;
    overnight: boolean;
    tolerance_minutes: number;
    covering: string | null;
    absence: string | null;
    status: 'present' | 'late' | 'absent' | 'pending' | 'excused';
    early: boolean;
    entry: string | null;
    exit: string | null;
    late_minutes: number;
    worked_minutes: number | null;
};

type Mark = {
    id: number;
    member_id: number;
    name: string;
    kind: 'in' | 'out';
    kind_label: string;
    marked_at: string;
    method_label: string;
    reason: string | null;
    voided: boolean;
    void_reason: string | null;
};

const STATUS: Record<
    Row['status'],
    {
        label: string;
        variant: 'default' | 'secondary' | 'destructive' | 'outline';
    }
> = {
    present: { label: 'Presente', variant: 'secondary' },
    late: { label: 'Tarde', variant: 'outline' },
    absent: { label: 'Ausente', variant: 'destructive' },
    pending: { label: 'Por llegar', variant: 'outline' },
    excused: { label: 'Justificada', variant: 'outline' },
};

function shiftDay(day: string, offset: number): string {
    const date = new Date(`${day}T12:00:00Z`);
    date.setUTCDate(date.getUTCDate() + offset);

    return date.toISOString().slice(0, 10);
}

/**
 * PE3 (PER-07): la asistencia del día comparada con los turnos. La administración agrega marcas a mano
 * o anula las equivocadas, siempre con motivo; no se borra nada.
 */
export default function StaffAttendance({
    day,
    today,
    rows,
    marks,
    members,
    can,
}: {
    day: string;
    today: string;
    rows: Row[];
    marks: Mark[];
    members: { id: number; name: string }[];
    can: { manage: boolean };
}) {
    const go = (next: string) =>
        router.get(
            attendance({ query: { dia: next } }).url,
            {},
            { preserveScroll: true },
        );

    return (
        <>
            <Head title="Asistencia del personal" />

            <div className="max-w-4xl space-y-8 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Asistencia del personal"
                        description="Las marcas de portería y del propio personal, comparadas con los turnos."
                    />
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <Link href={report()}>
                                <BarChart3 />
                                Reporte del período
                            </Link>
                        </Button>
                        {can.manage && (
                            <Button variant="outline" asChild>
                                <Link href={siteCode()}>
                                    <QrCode />
                                    QR del condominio
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        variant="outline"
                        size="icon"
                        aria-label="Día anterior"
                        onClick={() => go(shiftDay(day, -1))}
                    >
                        <ChevronLeft />
                    </Button>
                    <Input
                        type="date"
                        value={day}
                        max={today}
                        aria-label="Día"
                        className="w-auto"
                        onChange={(event) =>
                            event.target.value && go(event.target.value)
                        }
                    />
                    <Button
                        variant="outline"
                        size="icon"
                        aria-label="Día siguiente"
                        disabled={day >= today}
                        onClick={() => go(shiftDay(day, 1))}
                    >
                        <ChevronRight />
                    </Button>
                    <span className="text-sm text-muted-foreground">
                        {formatDate(day)}
                    </span>
                </div>

                <section className="space-y-3">
                    <h2 className="font-medium">Turnos</h2>
                    {rows.length === 0 ? (
                        <p className="rounded-lg border p-6 text-sm text-muted-foreground">
                            No hay turnos este día.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border text-sm">
                            {rows.map((row) => (
                                <li
                                    key={row.key}
                                    className="flex flex-wrap items-start justify-between gap-3 px-4 py-3"
                                    data-row={row.name}
                                >
                                    <div className="space-y-1">
                                        <p className="font-medium">
                                            {row.name}
                                            <span className="font-normal text-muted-foreground">
                                                {' '}
                                                · {row.position_label}
                                            </span>
                                        </p>
                                        <p className="text-muted-foreground">
                                            {row.starts_at} a {row.ends_at}
                                            {row.overnight && ' (+1)'} ·
                                            tolerancia {row.tolerance_minutes}{' '}
                                            min
                                        </p>
                                        {row.covering && (
                                            <p className="text-muted-foreground">
                                                Cubre a {row.covering}
                                            </p>
                                        )}
                                        {row.status === 'excused' &&
                                            row.absence && (
                                                <p className="text-muted-foreground">
                                                    {row.absence}, sin reemplazo
                                                </p>
                                            )}
                                    </div>
                                    <div className="space-y-1 text-right">
                                        <div className="flex flex-wrap justify-end gap-1">
                                            <Badge
                                                variant={
                                                    STATUS[row.status].variant
                                                }
                                            >
                                                {STATUS[row.status].label}
                                                {row.status === 'late' &&
                                                    ` (${row.late_minutes} min)`}
                                            </Badge>
                                            {row.early && (
                                                <Badge variant="outline">
                                                    Salió antes
                                                </Badge>
                                            )}
                                        </div>
                                        <p className="text-muted-foreground tabular-nums">
                                            {row.entry ?? '—'} →{' '}
                                            {row.exit ?? '—'}
                                            {row.worked_minutes !== null &&
                                                ` · ${formatWorked(row.worked_minutes)}`}
                                        </p>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="space-y-3">
                    <h2 className="font-medium">Marcas del día</h2>
                    {marks.length === 0 ? (
                        <p className="rounded-lg border p-6 text-sm text-muted-foreground">
                            Nadie marcó este día.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border text-sm">
                            {marks.map((mark) => (
                                <MarkRow
                                    key={mark.id}
                                    mark={mark}
                                    manage={can.manage}
                                />
                            ))}
                        </ul>
                    )}
                </section>

                {can.manage && <ManualMark day={day} members={members} />}
            </div>
        </>
    );
}

function MarkRow({ mark, manage }: { mark: Mark; manage: boolean }) {
    const [voiding, setVoiding] = useState(false);
    const form = useForm({ reason: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(voidMark(mark.id).url, {
            preserveScroll: true,
            onSuccess: () => setVoiding(false),
        });
    };

    return (
        <li className="space-y-2 px-4 py-3" data-mark={mark.name}>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div
                    className={
                        mark.voided ? 'text-muted-foreground line-through' : ''
                    }
                >
                    <span className="font-medium tabular-nums">
                        {formatTime(mark.marked_at)}
                    </span>{' '}
                    · {mark.name} · {mark.kind_label}
                    <span className="text-muted-foreground">
                        {' '}
                        · {mark.method_label}
                    </span>
                </div>
                {manage && !mark.voided && !voiding && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => setVoiding(true)}
                    >
                        Anular
                    </Button>
                )}
            </div>
            {mark.reason && (
                <p className="text-muted-foreground">Motivo: {mark.reason}</p>
            )}
            {mark.voided && (
                <p className="text-muted-foreground">
                    Anulada: {mark.void_reason}
                </p>
            )}
            {voiding && (
                <form
                    onSubmit={submit}
                    className="flex flex-wrap items-start gap-2"
                    data-form="void"
                >
                    <div className="min-w-56 flex-1">
                        <Field
                            id={`void-${mark.id}`}
                            label="Motivo de la anulación"
                            error={form.errors.reason}
                        >
                            <Input
                                id={`void-${mark.id}`}
                                value={form.data.reason}
                                onChange={(event) =>
                                    form.setData('reason', event.target.value)
                                }
                                required
                                maxLength={255}
                            />
                        </Field>
                    </div>
                    <div className="flex gap-2 pt-6">
                        <Button
                            type="submit"
                            variant="destructive"
                            disabled={form.processing}
                        >
                            Anular
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => setVoiding(false)}
                        >
                            Cancelar
                        </Button>
                    </div>
                </form>
            )}
        </li>
    );
}

function ManualMark({
    day,
    members,
}: {
    day: string;
    members: { id: number; name: string }[];
}) {
    const form = useForm({
        staff_member_id: '',
        kind: 'in',
        date: day,
        time: '',
        reason: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, date: day }));
        form.post(store().url, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <details className="rounded-lg border p-4" data-manual>
            <summary className="cursor-pointer font-medium">
                Agregar una marca a mano
            </summary>
            <form
                onSubmit={submit}
                className="mt-4 space-y-4"
                data-form="manual"
            >
                <div className="grid items-start gap-4 sm:grid-cols-3">
                    <Field
                        id="manual-member"
                        label="Persona"
                        error={form.errors.staff_member_id}
                    >
                        <NativeSelect
                            id="manual-member"
                            value={form.data.staff_member_id}
                            onChange={(event) =>
                                form.setData(
                                    'staff_member_id',
                                    event.target.value,
                                )
                            }
                            required
                        >
                            <option value="">Elegí…</option>
                            {members.map((member) => (
                                <option key={member.id} value={member.id}>
                                    {member.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field
                        id="manual-kind"
                        label="Marca"
                        error={form.errors.kind}
                    >
                        <NativeSelect
                            id="manual-kind"
                            value={form.data.kind}
                            onChange={(event) =>
                                form.setData('kind', event.target.value)
                            }
                        >
                            <option value="in">Entrada</option>
                            <option value="out">Salida</option>
                        </NativeSelect>
                    </Field>
                    <Field
                        id="manual-time"
                        label="Hora"
                        error={form.errors.time ?? form.errors.date}
                    >
                        <Input
                            id="manual-time"
                            type="time"
                            value={form.data.time}
                            onChange={(event) =>
                                form.setData('time', event.target.value)
                            }
                            required
                        />
                    </Field>
                </div>
                <Field
                    id="manual-reason"
                    label="Motivo"
                    hint="Por ejemplo: se olvidó la credencial."
                    error={form.errors.reason}
                >
                    <Input
                        id="manual-reason"
                        value={form.data.reason}
                        onChange={(event) =>
                            form.setData('reason', event.target.value)
                        }
                        required
                        maxLength={255}
                    />
                </Field>
                <Button type="submit" disabled={form.processing}>
                    Agregar
                </Button>
            </form>
        </details>
    );
}

StaffAttendance.layout = {
    breadcrumbs: [
        { title: 'Personal', href: index() },
        { title: 'Asistencia', href: attendance() },
    ],
};
