import { Head, router } from '@inertiajs/react';
import { ExportMenu } from '@/components/export-menu';
import Heading from '@/components/heading';
import type { Column, RangeFilters } from '@/components/reports/date-range';
import { DateRange, ReportTable } from '@/components/reports/date-range';
import { useTenant } from '@/hooks/use-tenant';
import { formatMoney, formatNumber } from '@/lib/format';
import { board, report as reportRoute } from '@/routes/condominium/tasks';

type Row = {
    key: string;
    name: string;
    created: number;
    done: number;
    open: number;
    overdue: number;
    resolution_hours: number | null;
    cost: number;
};

/** 0,4 → "menos de 1 h"; 30 → "30 h"; 50 → "2,1 días". */
const duration = (hours: number | null) => {
    if (hours === null) {
        return '—';
    }

    if (hours < 1) {
        return 'menos de 1 h';
    }

    return hours < 48
        ? `${formatNumber(hours, 1)} h`
        : `${formatNumber(hours / 24, 1)} días`;
};

export default function TaskReport({
    filters,
    totals,
    categories,
    locations,
}: {
    filters: RangeFilters;
    totals: Row;
    categories: Row[];
    locations: Row[];
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const go = (changes: Partial<RangeFilters>) =>
        router.get(
            reportRoute({ query: { ...filters, ...changes } }).url,
            {},
            { preserveScroll: true },
        );
    const columns = (first: string): Column<Row>[] => [
        { label: first, value: (row) => row.name },
        { label: 'Creadas', align: 'right', value: (row) => row.created },
        { label: 'Finalizadas', align: 'right', value: (row) => row.done },
        { label: 'Abiertas', align: 'right', value: (row) => row.open },
        {
            label: 'Vencidas',
            align: 'right',
            value: (row) =>
                row.overdue > 0 ? (
                    <span className="text-destructive">{row.overdue}</span>
                ) : (
                    0
                ),
        },
        {
            label: 'Para resolver',
            align: 'right',
            value: (row) => duration(row.resolution_hours),
        },
        {
            label: 'Costo',
            align: 'right',
            value: (row) => formatMoney(row.cost, currency),
        },
    ];

    return (
        <>
            <Head title="Reporte de mantenimiento" />

            <div className="max-w-5xl space-y-8 p-4">
                <div className="space-y-4">
                    <Heading
                        title="Reporte de mantenimiento"
                        description="Las tareas creadas en el rango: cuántas se terminaron, cuánto tardaron en promedio y lo gastado en ellas (los egresos aplicados a cada tarea)."
                    />
                    <DateRange filters={filters} onChange={go}>
                        <p className="pb-2 text-sm" data-total>
                            {totals.created === 1
                                ? '1 tarea'
                                : `${totals.created} tareas`}{' '}
                            · {formatMoney(totals.cost, currency)}
                        </p>
                    </DateRange>
                </div>

                <ReportTable
                    title="Por categoría"
                    action={
                        <ExportMenu
                            type="tasks.report"
                            filters={{ ...filters, by: 'category' }}
                        />
                    }
                    columns={columns('Categoría')}
                    rows={categories}
                    rowKey={(row) => row.key}
                    empty="No hay tareas creadas en el rango."
                    total={totals}
                />

                <ReportTable
                    title="Por ubicación"
                    action={
                        <ExportMenu
                            type="tasks.report"
                            filters={{ ...filters, by: 'location' }}
                        />
                    }
                    columns={columns('Ubicación')}
                    rows={locations}
                    rowKey={(row) => row.key}
                    empty="No hay tareas creadas en el rango."
                    total={totals}
                />
            </div>
        </>
    );
}

TaskReport.layout = {
    breadcrumbs: [
        { title: 'Tareas', href: board() },
        { title: 'Reporte de mantenimiento', href: reportRoute() },
    ],
};
