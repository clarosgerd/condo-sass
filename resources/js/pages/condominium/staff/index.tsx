import { Head, Link, router, useForm } from '@inertiajs/react';
import { CalendarDays, Clock, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { AbsenceFields } from '@/components/staff/absence-fields';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Field } from '@/components/tenancy/field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';
import { attendance, index, week } from '@/routes/condominium/staff';
import {
    destroy,
    replacement as setReplacement,
    store,
} from '@/routes/condominium/staff/absences';
import type { StaffOption } from '@/types';

type Row = {
    id: number;
    name: string;
    document_number: string | null;
    phone: string | null;
    position_label: string;
    starts_on: string;
    ends_on: string | null;
    notes: string | null;
    state: 'current' | 'upcoming';
};

type Absence = {
    id: number;
    member_id: number;
    name: string;
    kind_label: string;
    starts_on: string;
    ends_on: string;
    notes: string | null;
    current: boolean;
    replacement: { id: number; name: string } | null;
};

type Option = { id: number; name: string };

/** PE1 y PE2: quién trabaja en el condominio, y sus ausencias con quién las cubre. */
export default function CondominiumStaff({
    assignments,
    absences,
    options,
    today,
    can,
}: {
    assignments: Row[];
    absences: Absence[];
    options: {
        members: Option[];
        replacements: Option[];
        kinds: StaffOption[];
    } | null;
    today: string;
    can: { manage: boolean };
}) {
    return (
        <>
            <Head title="Personal" />

            <div className="max-w-4xl space-y-8 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Personal"
                        description="Quién trabaja en el condominio. Lo asigna la administradora; para cambiar algo, pedíselo a ella."
                    />
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <Link href={week()}>
                                <CalendarDays />
                                Turnos de la semana
                            </Link>
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={attendance()}>
                                <Clock />
                                Asistencia
                            </Link>
                        </Button>
                    </div>
                </div>

                {assignments.length === 0 ? (
                    <p className="rounded-lg border p-6 text-sm text-muted-foreground">
                        La administradora todavía no asignó personal a este
                        condominio.
                    </p>
                ) : (
                    <ul className="divide-y rounded-lg border text-sm">
                        {assignments.map((row) => (
                            <li
                                key={row.id}
                                className="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                                data-staff={row.name}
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
                                        {[
                                            row.document_number &&
                                                `CI ${row.document_number}`,
                                            row.phone,
                                            `desde ${formatDate(row.starts_on)}${row.ends_on ? ` hasta ${formatDate(row.ends_on)}` : ''}`,
                                            row.notes,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </p>
                                </div>
                                {row.state === 'upcoming' && (
                                    <Badge variant="outline">Por empezar</Badge>
                                )}
                            </li>
                        ))}
                    </ul>
                )}

                <section className="space-y-3">
                    <h2 className="font-medium">Ausencias</h2>
                    {absences.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Nadie falta hoy ni tiene una ausencia por delante.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border text-sm">
                            {absences.map((absence) => (
                                <AbsenceRow
                                    key={absence.id}
                                    absence={absence}
                                    replacements={options?.replacements ?? []}
                                    manage={can.manage}
                                />
                            ))}
                        </ul>
                    )}
                    {can.manage &&
                        options !== null &&
                        options.members.length > 0 && (
                            <NewAbsence options={options} today={today} />
                        )}
                </section>
            </div>
        </>
    );
}

function AbsenceRow({
    absence,
    replacements,
    manage,
}: {
    absence: Absence;
    replacements: Option[];
    manage: boolean;
}) {
    const change = (value: string) =>
        router.put(
            setReplacement(absence.id).url,
            { replacement_id: value === '' ? null : Number(value) },
            { preserveScroll: true },
        );
    const remove = () => {
        if (
            confirm(
                `¿Quitar la ausencia de ${absence.name}? Vale en todos sus condominios.`,
            )
        ) {
            router.delete(destroy(absence.id).url, { preserveScroll: true });
        }
    };

    return (
        <li
            className="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
            data-absence={absence.name}
        >
            <div className="space-y-1">
                <p className="font-medium">
                    {absence.name}
                    <span className="font-normal text-muted-foreground">
                        {' '}
                        · {absence.kind_label} · {formatDate(absence.starts_on)}{' '}
                        al {formatDate(absence.ends_on)}
                    </span>
                </p>
                {absence.notes && (
                    <p className="text-muted-foreground">{absence.notes}</p>
                )}
            </div>
            <div className="flex flex-wrap items-center gap-2">
                {absence.current && (
                    <Badge variant="destructive">Falta hoy</Badge>
                )}
                {manage ? (
                    <>
                        <NativeSelect
                            value={absence.replacement?.id ?? ''}
                            onChange={(event) => change(event.target.value)}
                            className="w-56"
                            aria-label={`Quién cubre a ${absence.name}`}
                        >
                            <option value="">Sin reemplazo</option>
                            {replacements
                                .filter(
                                    (option) => option.id !== absence.member_id,
                                )
                                .map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {option.name}
                                    </option>
                                ))}
                        </NativeSelect>
                        <Button
                            size="icon"
                            variant="ghost"
                            onClick={remove}
                            aria-label={`Quitar la ausencia de ${absence.name}`}
                        >
                            <Trash2 />
                        </Button>
                    </>
                ) : (
                    <span className="text-muted-foreground">
                        {absence.replacement
                            ? `La cubre ${absence.replacement.name}`
                            : 'Sin reemplazo'}
                    </span>
                )}
            </div>
        </li>
    );
}

function NewAbsence({
    options,
    today,
}: {
    options: {
        members: Option[];
        replacements: Option[];
        kinds: StaffOption[];
    };
    today: string;
}) {
    const form = useForm({
        staff_member_id: String(options.members[0]?.id ?? ''),
        replacement_id: '',
        kind: options.kinds[0]?.value ?? '',
        starts_on: today,
        ends_on: today,
        notes: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(store().url, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <details className="rounded-lg border p-4">
            <summary className="cursor-pointer text-sm font-medium">
                Cargar una ausencia
            </summary>
            <form onSubmit={submit} className="space-y-4 pt-4">
                <div className="grid items-start gap-4 sm:grid-cols-2">
                    <Field
                        id="staff_member_id"
                        label="Persona"
                        error={form.errors.staff_member_id}
                    >
                        <NativeSelect
                            id="staff_member_id"
                            value={form.data.staff_member_id}
                            onChange={(event) =>
                                form.setData(
                                    'staff_member_id',
                                    event.target.value,
                                )
                            }
                        >
                            {options.members.map((option) => (
                                <option key={option.id} value={option.id}>
                                    {option.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field
                        id="replacement_id"
                        label="La cubre"
                        hint="Del personal de la administradora. Se puede elegir después."
                        error={form.errors.replacement_id}
                    >
                        <NativeSelect
                            id="replacement_id"
                            value={form.data.replacement_id}
                            onChange={(event) =>
                                form.setData(
                                    'replacement_id',
                                    event.target.value,
                                )
                            }
                        >
                            <option value="">Sin reemplazo</option>
                            {options.replacements
                                .filter(
                                    (option) =>
                                        String(option.id) !==
                                        form.data.staff_member_id,
                                )
                                .map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {option.name}
                                    </option>
                                ))}
                        </NativeSelect>
                    </Field>
                    <AbsenceFields
                        data={form.data}
                        errors={form.errors}
                        onChange={(field, value) => form.setData(field, value)}
                        kinds={options.kinds}
                    />
                </div>
                <p className="text-xs text-muted-foreground">
                    La ausencia vale en todos los condominios donde trabaja; el
                    reemplazo es solo para este.
                </p>
                <Button type="submit" disabled={form.processing}>
                    Cargar
                </Button>
            </form>
        </details>
    );
}

CondominiumStaff.layout = {
    breadcrumbs: [{ title: 'Personal', href: index() }],
};
