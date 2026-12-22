import { Head, Link } from '@inertiajs/react';
import { PaymentsTabs } from '@/components/billing/payments-tabs';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable, useListing } from '@/components/data-table';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime, formatMoney } from '@/lib/format';
import { index as payments } from '@/routes/condominium/billing/payments';
import { index, report, show } from '@/routes/condominium/billing/qr-payments';
import type { Option, Paginated, QrPaymentRow } from '@/types';

/** W2 (PAY-05): los pagos por QR. Por defecto, los que esperan una decisión. */
export default function QrPaymentsIndex({
    payments: rows,
    filters,
    statuses,
    pending_requests,
    can,
}: {
    payments: Paginated<QrPaymentRow>;
    filters: ListingFilters & { status: string };
    statuses: Option[];
    pending_requests: number;
    can: { manage_bank: boolean };
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const timezone = tenant?.timezone;
    const url = index().url;
    const apply = useListing(url, filters);

    const columns: Column<QrPaymentRow>[] = [
        {
            key: 'created_at',
            label: 'Generado',
            sortable: true,
            render: (item) => (
                <Link href={show(item.id)} className="hover:underline">
                    {formatDateTime(item.created_at, timezone)}
                </Link>
            ),
        },
        {
            key: 'unit',
            label: 'Unidad',
            render: (item) => <span className="font-medium">{item.unit}</span>,
        },
        {
            key: 'resident',
            label: 'Residente',
            render: (item) => item.resident ?? '—',
        },
        {
            key: 'amount',
            label: 'Monto del QR',
            sortable: true,
            align: 'right',
            render: (item) => formatMoney(item.amount, currency),
        },
        {
            key: 'paid_at',
            label: 'Pagado el',
            sortable: true,
            render: (item) =>
                item.paid_at ? formatDateTime(item.paid_at, timezone) : '—',
        },
        {
            key: 'paid_amount',
            label: 'Recibido',
            align: 'right',
            render: (item) =>
                item.paid_amount === null
                    ? '—'
                    : formatMoney(item.paid_amount, currency),
        },
        {
            key: 'status',
            label: 'Estado',
            render: (item) => (
                <>
                    <Badge
                        variant={
                            item.needs_review || item.to_refund
                                ? 'destructive'
                                : item.status === 'paid'
                                  ? 'default'
                                  : 'secondary'
                        }
                    >
                        {item.status_label}
                    </Badge>
                    {item.review_label && (
                        <span className="block text-muted-foreground">
                            {item.review_label}
                        </span>
                    )}
                </>
            ),
        },
    ];

    return (
        <>
            <Head title="Pagos por QR" />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Abonos"
                        description="Los pagos por QR se registran solos. Los que no calzan esperan acá a que decidas si se aplican o se devuelven."
                    />
                    <Button asChild variant="outline">
                        <Link href={report()}>Conciliación por día</Link>
                    </Button>
                </div>

                <PaymentsTabs
                    active="qr"
                    pending={pending_requests}
                    canManageBank={can.manage_bank}
                />

                <DataTable
                    exportType="billing.qr-payments"
                    url={url}
                    rows={rows}
                    columns={columns}
                    filters={filters}
                    rowKey={(item) => item.id}
                    searchPlaceholder="Buscar por referencia"
                    emptyMessage={
                        filters.status === 'review'
                            ? 'No hay pagos por revisar.'
                            : 'No hay pagos en este estado.'
                    }
                    filteredMessage="Ningún pago coincide con el filtro."
                    filtered={filters.status !== 'review'}
                    toolbar={
                        <NativeSelect
                            value={filters.status}
                            onChange={(event) =>
                                apply({ status: event.target.value })
                            }
                            className="w-56"
                            aria-label="Estado"
                        >
                            {statuses.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </NativeSelect>
                    }
                />
            </div>
        </>
    );
}

QrPaymentsIndex.layout = {
    breadcrumbs: [
        { title: 'Abonos', href: payments() },
        { title: 'Pagos por QR', href: index() },
    ],
};
