import { Head } from '@inertiajs/react';
import { ExportMenu } from '@/components/export-menu';
import Heading from '@/components/heading';
import {
    CountsTable,
    ReportPeriod,
    ReportTotals,
    percent,
} from '@/components/staff/report-period';
import { formatShortDay } from '@/lib/format';
import { formatWorked } from '@/lib/staff';
import type { AttendanceCounts } from '@/lib/staff';
import { cn } from '@/lib/utils';
import { report } from '@/routes/condominium/staff';

type Person = AttendanceCounts & { member_id: number; name: string };
type Position = AttendanceCounts & { position_label: string };
type Day = { date: string; shifts: number; covered: number; uncovered: number };

/**
 * PE4 (PER-08): la asistencia y la cobertura del período en el condominio. El directorio ve los
 * totales, por puesto y por día; los nombres solo la administración.
 */
export default function StaffReport({
    from,
    to,
    today,
    max_days,
    totals,
    positions,
    days,
    people,
}: {
    from: string;
    to: string;
    today: string;
    max_days: number;
    totals: AttendanceCounts;
    positions: Position[];
    days: Day[];
    people: Person[] | null;
}) {
    return (
        <>
            <Head title="Asistencia del personal" />

            <div className="max-w-4xl space-y-8 p-4">
                <Heading
                    title="Asistencia del personal"
                    description="Cuántos turnos se cubrieron, las tardanzas, las ausencias y las horas trabajadas."
                />

                <div className="flex flex-wrap items-start justify-between gap-3">
                    <ReportPeriod
                        url={report().url}
                        from={from}
                        to={to}
                        today={today}
                        maxDays={max_days}
                    />
                    <ExportMenu
                        type={
                            people === null
                                ? 'staff.attendance'
                                : 'staff.attendance-people'
                        }
                        filters={{ desde: from, hasta: to }}
                    />
                </div>

                {totals.shifts === 0 ? (
                    <p className="rounded-lg border p-6 text-sm text-muted-foreground">
                        No hubo turnos en este período.
                    </p>
                ) : (
                    <>
                        <ReportTotals
                            items={[
                                {
                                    label: 'Cobertura',
                                    value: percent(totals),
                                    hint: `${totals.covered} de ${totals.shifts} turnos`,
                                },
                                {
                                    label: 'Tardanzas',
                                    value: String(totals.late),
                                    hint: `${totals.late_minutes} min en total`,
                                },
                                {
                                    label: 'Sin cubrir',
                                    value: String(
                                        totals.absent + totals.excused,
                                    ),
                                    hint: `${totals.absent} ausencias, ${totals.excused} faltas sin reemplazo`,
                                },
                                {
                                    label: 'Horas trabajadas',
                                    value: formatWorked(totals.worked_minutes),
                                    hint: `${totals.early} salidas antes`,
                                },
                            ]}
                        />

                        <section className="space-y-3">
                            <h2 className="font-medium">Por puesto</h2>
                            <CountsTable
                                rows={positions.map((row) => ({
                                    key: row.position_label,
                                    label: row.position_label,
                                    counts: row,
                                }))}
                                first="Puesto"
                            />
                        </section>

                        {people && (
                            <section className="space-y-3">
                                <h2 className="font-medium">Por persona</h2>
                                <CountsTable
                                    rows={people.map((row) => ({
                                        key: String(row.member_id),
                                        label: row.name,
                                        counts: row,
                                    }))}
                                    first="Persona"
                                />
                            </section>
                        )}

                        <section className="space-y-3">
                            <h2 className="font-medium">Por día</h2>
                            <ul
                                className="grid grid-cols-2 gap-2 text-sm sm:grid-cols-4 lg:grid-cols-7"
                                data-days
                            >
                                {days.map((day) => (
                                    <li
                                        key={day.date}
                                        className={cn(
                                            'rounded-md border p-2',
                                            day.uncovered > 0 &&
                                                'border-destructive/60 bg-destructive/5',
                                        )}
                                        data-day={day.date}
                                    >
                                        <p className="text-xs text-muted-foreground">
                                            {formatShortDay(day.date)}
                                        </p>
                                        <p className="tabular-nums">
                                            {day.shifts === 0
                                                ? 'Sin turnos'
                                                : `${day.covered}/${day.shifts}`}
                                        </p>
                                        {day.uncovered > 0 && (
                                            <p className="text-xs text-destructive">
                                                {day.uncovered} sin cubrir
                                            </p>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </section>
                    </>
                )}
            </div>
        </>
    );
}

StaffReport.layout = {
    breadcrumbs: [{ title: 'Asistencia del personal', href: report() }],
};
