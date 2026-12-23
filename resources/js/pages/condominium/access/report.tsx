import { Head, router } from '@inertiajs/react';
import { ExportMenu } from '@/components/export-menu';
import Heading from '@/components/heading';
import type { RangeFilters } from '@/components/reports/date-range';
import { DateRange, ReportTable } from '@/components/reports/date-range';
import { formatDate } from '@/lib/format';
import { log, report as reportRoute } from '@/routes/condominium/access';

type Count = { count: number };

const plural = (count: number, one: string, many: string) =>
    count === 1 ? `1 ${one}` : `${count} ${many}`;

export default function GateReport({
    filters,
    totals,
    days,
    hours,
    types,
    units,
}: {
    filters: RangeFilters;
    totals: {
        visits: number;
        restricted: number;
        invited: number;
        frequent: number;
        off_schedule: number;
    };
    days: (Count & { date: string })[];
    hours: (Count & { hour: number })[];
    types: (Count & { type: string; label: string })[];
    units: (Count & { id: number | null; label: string })[];
}) {
    const go = (changes: Partial<RangeFilters>) =>
        router.get(
            reportRoute({ query: { ...filters, ...changes } }).url,
            {},
            { preserveScroll: true },
        );
    const busiest = Math.max(1, ...hours.map((hour) => hour.count));
    const exportBy = (by: string) => (
        <ExportMenu type="access.report" filters={{ ...filters, by }} />
    );
    const count = { label: 'Ingresos', align: 'right' as const };

    return (
        <>
            <Head title="Reporte de ingresos" />

            <div className="max-w-4xl space-y-8 p-4">
                <div className="space-y-4">
                    <Heading
                        title="Reporte de ingresos"
                        description="Los ingresos registrados en portería en el rango: cuándo y a qué viviendas. Días y horas, en la hora del condominio."
                    />
                    <DateRange filters={filters} onChange={go}>
                        <p className="pb-2 text-sm" data-total>
                            {plural(totals.visits, 'ingreso', 'ingresos')}
                        </p>
                    </DateRange>
                </div>

                <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    {[
                        ['Con invitación', totals.invited],
                        ['Visitas frecuentes', totals.frequent],
                        ['Fuera de horario', totals.off_schedule],
                        ['Restringidos detectados', totals.restricted],
                    ].map(([label, value]) => (
                        <div
                            key={label}
                            className="rounded-lg border p-3"
                            data-metric={label}
                        >
                            <dt className="text-xs text-muted-foreground">
                                {label}
                            </dt>
                            <dd
                                className={`text-xl font-semibold ${label === 'Restringidos detectados' && Number(value) > 0 ? 'text-destructive' : ''}`}
                            >
                                {value}
                            </dd>
                        </div>
                    ))}
                </dl>

                <ReportTable
                    title="Por tipo"
                    action={exportBy('type')}
                    columns={[
                        { label: 'Tipo', value: (row) => row.label },
                        { ...count, value: (row) => row.count },
                    ]}
                    rows={types}
                    rowKey={(row) => row.type}
                    empty="No hay ingresos en el rango."
                />

                <section className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="font-medium">Por hora del día</h2>
                        {exportBy('hour')}
                    </div>
                    <div className="space-y-1 rounded-lg border p-4">
                        {hours.map((hour) => (
                            <div
                                key={hour.hour}
                                className="flex items-center gap-3 text-sm"
                                data-hour={hour.hour}
                            >
                                <span className="w-12 shrink-0 text-muted-foreground tabular-nums">
                                    {String(hour.hour).padStart(2, '0')}:00
                                </span>
                                <div className="h-3 flex-1 rounded bg-muted">
                                    <div
                                        className="h-3 rounded bg-primary"
                                        style={{
                                            width: `${(hour.count / busiest) * 100}%`,
                                        }}
                                    />
                                </div>
                                <span className="w-10 shrink-0 text-right tabular-nums">
                                    {hour.count}
                                </span>
                            </div>
                        ))}
                    </div>
                </section>

                <ReportTable
                    title="Viviendas con más ingresos"
                    action={exportBy('unit')}
                    columns={[
                        { label: 'Vivienda', value: (row) => row.label },
                        { ...count, value: (row) => row.count },
                    ]}
                    rows={units}
                    rowKey={(row) => row.id ?? 'none'}
                    empty="No hay ingresos en el rango."
                />

                <ReportTable
                    title="Por día"
                    action={exportBy('day')}
                    columns={[
                        {
                            label: 'Día',
                            value: (row) => formatDate(row.date),
                        },
                        { ...count, value: (row) => row.count },
                    ]}
                    rows={days}
                    rowKey={(row) => row.date}
                    empty="No hay días en el rango."
                />
            </div>
        </>
    );
}

GateReport.layout = {
    breadcrumbs: [
        { title: 'Bitácora', href: log() },
        { title: 'Reporte de ingresos', href: reportRoute() },
    ],
};
