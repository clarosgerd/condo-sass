import { Head, Link } from '@inertiajs/react';
import {
    PaymentsTabs,
    requestStatusVariant,
} from '@/components/billing/payments-tabs';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable, useListing } from '@/components/data-table';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';
import { index, show } from '@/routes/condominium/billing/payment-requests';
import { index as payments } from '@/routes/condominium/billing/payments';
import type { Option, Paginated, PaymentRequestRow } from '@/types';

export default function PaymentRequestsIndex({
    requests,
    filters,
    statuses,
    pending_requests,
    can,
}: {
    requests: Paginated<PaymentRequestRow>;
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

    const columns: Column<PaymentRequestRow>[] = [
        {
            key: 'created_at',
            label: 'Recibida',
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
            key: 'submitter',
            label: 'Residente',
            render: (item) => item.submitter ?? '—',
        },
        {
            key: 'paid_on',
            label: 'Pagó el',
            sortable: true,
            render: (item) =>
                `${formatDate(item.paid_on)} · ${item.method_label}`,
        },
        {
            key: 'reference',
            label: 'Referencia',
            render: (item) => (
                <span className="text-muted-foreground">
                    {item.reference ?? '—'}
                </span>
            ),
        },
        {
            key: 'amount',
            label: 'Monto',
            sortable: true,
            align: 'right',
            render: (item) => formatMoney(item.amount, currency),
        },
        {
            key: 'status',
            label: 'Estado',
            render: (item) => (
                <Badge variant={requestStatusVariant(item.status)}>
                    {item.status_label}
                </Badge>
            ),
        },
    ];

    return (
        <>
            <Head title="Solicitudes de pago" />

            <div className="space-y-6 p-4">
                <Heading
                    title="Abonos"
                    description="Los residentes avisan que pagaron, con el comprobante. Al aprobar se registra el abono con su recibo; al rechazar, el residente recibe el motivo por correo."
                />

                <PaymentsTabs
                    active="requests"
                    pending={pending_requests}
                    canManageBank={can.manage_bank}
                />

                <DataTable
                    exportType="billing.payment-requests"
                    url={url}
                    rows={requests}
                    columns={columns}
                    filters={filters}
                    rowKey={(item) => item.id}
                    searchPlaceholder="Buscar por referencia"
                    emptyMessage={
                        filters.status === 'pending'
                            ? 'No hay solicitudes por revisar.'
                            : 'Todavía no hay solicitudes.'
                    }
                    filteredMessage="Ninguna solicitud coincide con el filtro."
                    filtered={filters.status !== 'pending'}
                    toolbar={
                        <NativeSelect
                            value={filters.status}
                            onChange={(event) =>
                                apply({ status: event.target.value })
                            }
                            className="w-48"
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

PaymentRequestsIndex.layout = {
    breadcrumbs: [
        { title: 'Abonos', href: payments() },
        { title: 'Solicitudes de pago', href: index() },
    ],
};
