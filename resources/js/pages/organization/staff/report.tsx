import { Head, Link } from '@inertiajs/react';
import { ExportMenu } from '@/components/export-menu';
import Heading from '@/components/heading';
import {
    CountsTable,
    ReportPeriod,
    ReportTotals,
    percent,
} from '@/components/staff/report-period';
import { Badge } from '@/components/ui/badge';
import { formatDate } from '@/lib/format';
import type { AttendanceCounts } from '@/lib/staff';
import { formatWorked } from '@/lib/staff';
import { report, start } from '@/routes/organization/staff';
import { exportMethod } from '@/routes/organization/staff/report';

type Uncovered = {
    key: string;
    name: string;
    position_label: string;
    starts_at: string;
    ends_at: string;
    status: 'absent' | 'excused';
    absence: string | null;
};

type CondominiumRow = {
    id: number;
    name: string;
    today: {
        shifts: number;
        covered: number;
        pending: number;
        uncovered: Uncovered[];
    };
    totals: AttendanceCounts;
};

type Person = AttendanceCounts & {
    member_id: number;
    name: string;
    condominium: string;
};

/**
 * PE4 (PER-08): la administradora ve todos sus condominios: cómo viene hoy cada uno, con los turnos que
 * quedaron sin cubrir, y la asistencia y las horas del período por condominio y por persona.
 */
export default function OrganizationStaffReport({
    organization,
    from,
    to,
    today,
    max_days,
    condominiums,
    people,
}: {
    organization: { id: number; name: string };
    from: string;
    to: string;
    today: string;
    max_days: number;
    condominiums: CondominiumRow[];
    people: Person[];
}) {
    const sum = (key: keyof AttendanceCounts) =>
        condominiums.reduce((total, row) => total + row.totals[key], 0);
    const totals = { shifts: sum('shifts'), covered: sum('covered') };

    return (
        <>
            <Head title="Asistencia del personal" />

            <div className="max-w-5xl space-y-8 p-4">
                <Heading
                    title="Asistencia del personal"
                    description={`Todos los condominios de ${organization.name}.`}
                />

                {condominiums.length === 0 ? (
                    <p className="rounded-lg border p-6 text-sm text-muted-foreground">
                        Todavía no hay turnos cargados. Asigná a tu personal y
                        cargale los turnos desde{' '}
                        <Link href={start()} className="underline">
                            Personal
                        </Link>
                        .
                    </p>
                ) : (
                    <>
                        <section className="space-y-3">
                            <h2 className="font-medium">
                                Hoy, {formatDate(today)}
                            </h2>
                            <ul
                                className="grid gap-3 md:grid-cols-2"
                                data-today
                            >
                                {condominiums.map((row) => (
                                    <li
                                        key={row.id}
                                        className="space-y-2 rounded-lg border p-4 text-sm"
                                        data-condominium={row.name}
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <p className="font-medium">
                                                {row.name}
                                            </p>
                                            {row.today.uncovered.length > 0 ? (
                                                <Badge variant="destructive">
                                                    {row.today.uncovered.length}{' '}
                                                    sin cubrir
                                                </Badge>
                                            ) : (
                                                <Badge variant="secondary">
                                                    Al día
                                                </Badge>
                                            )}
                                        </div>
                                        <p className="text-muted-foreground">
                                            {row.today.shifts === 0
                                                ? 'Hoy no hay turnos.'
                                                : `${row.today.covered} de ${row.today.shifts} cubiertos · ${row.today.pending} por llegar`}
                                        </p>
                                        {row.today.uncovered.length > 0 && (
                                            <ul className="space-y-1">
                                                {row.today.uncovered.map(
                                                    (slot) => (
                                                        <li
                                                            key={slot.key}
                                                            className="text-destructive"
                                                        >
                                                            {slot.starts_at} a{' '}
                                                            {slot.ends_at} ·{' '}
                                                            {slot.name} (
                                                            {
                                                                slot.position_label
                                                            }
                                                            ):{' '}
                                                            {slot.status ===
                                                            'absent'
                                                                ? 'no marcó la entrada'
                                                                : `${slot.absence?.toLowerCase()}, sin reemplazo`}
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </section>

                        <section className="space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <h2 className="font-medium">Período</h2>
                                <ExportMenu
                                    filters={{ desde: from, hasta: to }}
                                    url={(query) =>
                                        exportMethod.url(organization.id, {
                                            query,
                                        })
                                    }
                                />
                            </div>
                            <ReportPeriod
                                url={report(organization.id).url}
                                from={from}
                                to={to}
                                today={today}
                                maxDays={max_days}
                            />
                            <ReportTotals
                                items={[
                                    {
                                        label: 'Cobertura',
                                        value: percent(totals),
                                        hint: `${totals.covered} de ${totals.shifts} turnos`,
                                    },
                                    {
                                        label: 'Tardanzas',
                                        value: String(sum('late')),
                                        hint: `${sum('late_minutes')} min en total`,
                                    },
                                    {
                                        label: 'Sin cubrir',
                                        value: String(
                                            sum('absent') + sum('excused'),
                                        ),
                                    },
                                    {
                                        label: 'Horas trabajadas',
                                        value: formatWorked(
                                            sum('worked_minutes'),
                                        ),
                                    },
                                ]}
                            />
                            <CountsTable
                                first="Condominio"
                                rows={condominiums.map((row) => ({
                                    key: String(row.id),
                                    label: row.name,
                                    counts: row.totals,
                                }))}
                            />
                        </section>

                        {people.length > 0 && (
                            <section className="space-y-3">
                                <h2 className="font-medium">Por persona</h2>
                                <CountsTable
                                    first="Persona"
                                    rows={people.map((row) => ({
                                        key: `${row.member_id}-${row.condominium}`,
                                        label: row.name,
                                        sub: row.condominium,
                                        counts: row,
                                    }))}
                                />
                            </section>
                        )}
                    </>
                )}
            </div>
        </>
    );
}

OrganizationStaffReport.layout = (props: { organization: { id: number } }) => ({
    breadcrumbs: [
        { title: 'Personal', href: start() },
        { title: 'Asistencia', href: report(props.organization.id) },
    ],
});
