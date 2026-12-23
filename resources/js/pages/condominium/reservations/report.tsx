import { Head, router } from '@inertiajs/react';
import { ExportMenu } from '@/components/export-menu';
import Heading from '@/components/heading';
import type { RangeFilters } from '@/components/reports/date-range';
import { DateRange, ReportTable } from '@/components/reports/date-range';
import { useTenant } from '@/hooks/use-tenant';
import { formatMoney, formatNumber } from '@/lib/format';
import {
    calendar as calendarRoute,
    report as reportRoute,
} from '@/routes/condominium/reservations';

type Usage = {
    reservations: number;
    minutes: number;
    revenue: number;
    deposits_held: number;
    deposits_returned: number;
    deposits_kept: number;
};

type AmenityRow = Usage & { id: number; name: string };

export default function ReservationReport({
    filters,
    amenities,
    totals,
    others,
}: {
    filters: RangeFilters;
    amenities: AmenityRow[];
    totals: Usage;
    others: {
        pending: number;
        awaiting_payment: number;
        rejected: number;
        cancelled: number;
    };
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const money = (value: number) => formatMoney(value, currency);
    const go = (changes: Partial<RangeFilters>) =>
        router.get(
            reportRoute({ query: { ...filters, ...changes } }).url,
            {},
            { preserveScroll: true },
        );
    const right = 'right' as const;

    return (
        <>
            <Head title="Uso de las áreas comunes" />

            <div className="max-w-5xl space-y-8 p-4">
                <div className="space-y-4">
                    <Heading
                        title="Uso de las áreas comunes"
                        description="Las reservas aprobadas que empiezan en el rango. Los ingresos son el precio de las que se cobran; las garantías no son ingreso: se devuelven o se retienen."
                    />
                    <DateRange filters={filters} onChange={go}>
                        <p className="pb-2 text-sm" data-total>
                            {totals.reservations === 1
                                ? '1 reserva'
                                : `${totals.reservations} reservas`}{' '}
                            · {money(totals.revenue)}
                        </p>
                    </DateRange>
                </div>

                <ReportTable<AmenityRow>
                    title="Por área"
                    action={
                        <ExportMenu
                            type="reservations.report"
                            filters={filters}
                        />
                    }
                    columns={[
                        { label: 'Área', value: (row) => row.name },
                        {
                            label: 'Reservas',
                            align: right,
                            value: (row) => row.reservations,
                        },
                        {
                            label: 'Horas',
                            align: right,
                            value: (row) => formatNumber(row.minutes / 60, 1),
                        },
                        {
                            label: 'Ingresos',
                            align: right,
                            value: (row) => money(row.revenue),
                        },
                        {
                            label: 'Garantías en custodia',
                            align: right,
                            value: (row) => money(row.deposits_held),
                        },
                        {
                            label: 'Devueltas',
                            align: right,
                            value: (row) => money(row.deposits_returned),
                        },
                        {
                            label: 'Retenidas',
                            align: right,
                            value: (row) => money(row.deposits_kept),
                        },
                    ]}
                    rows={amenities}
                    rowKey={(row) => row.id}
                    empty="No hay áreas comunes."
                    total={{ id: 0, name: 'Total', ...totals }}
                />

                <section className="space-y-2 rounded-lg border p-4 text-sm">
                    <h2 className="font-medium">Sin aprobar en el rango</h2>
                    <p className="text-muted-foreground" data-others>
                        {others.pending} pendientes · {others.awaiting_payment}{' '}
                        esperando el pago · {others.rejected} rechazadas ·{' '}
                        {others.cancelled} canceladas
                    </p>
                </section>
            </div>
        </>
    );
}

ReservationReport.layout = {
    breadcrumbs: [
        { title: 'Reservas', href: calendarRoute() },
        { title: 'Reporte de uso', href: reportRoute() },
    ],
};
