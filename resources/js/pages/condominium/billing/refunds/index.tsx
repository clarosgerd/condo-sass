import { Head, Link } from '@inertiajs/react';
import { PaymentsTabs } from '@/components/billing/payments-tabs';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import Heading from '@/components/heading';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatMoney } from '@/lib/format';
import { index as payments, show } from '@/routes/condominium/billing/payments';
import { index } from '@/routes/condominium/billing/refunds';
import type { Paginated, RefundListRow } from '@/types';

export default function RefundsIndex({
    refunds,
    filters,
    pending_requests,
    can,
}: {
    refunds: Paginated<RefundListRow>;
    filters: ListingFilters;
    pending_requests: number;
    can: { manage_bank: boolean };
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';

    const columns: Column<RefundListRow>[] = [
        {
            key: 'refunded_on',
            label: 'Fecha',
            sortable: true,
            render: (refund) => formatDate(refund.refunded_on),
        },
        {
            key: 'unit',
            label: 'Unidad',
            render: (refund) => (
                <span className="font-medium">{refund.unit}</span>
            ),
        },
        {
            key: 'payment',
            label: 'Del abono',
            render: (refund) => (
                <Link
                    href={show(refund.payment_id)}
                    className="tabular-nums hover:underline"
                >
                    Recibo N.º {refund.receipt_number}
                </Link>
            ),
        },
        {
            key: 'reason',
            label: 'Motivo',
            render: (refund) => refund.reason,
        },
        {
            key: 'method',
            label: 'Devuelto por',
            render: (refund) =>
                `${refund.method_label}${refund.reference ? ` · Ref. ${refund.reference}` : ''}`,
        },
        {
            key: 'amount',
            label: 'Monto',
            sortable: true,
            align: 'right',
            render: (refund) => formatMoney(refund.amount, currency),
        },
    ];

    return (
        <>
            <Head title="Reintegros" />

            <div className="space-y-6 p-4">
                <Heading
                    title="Abonos"
                    description="Lo que se devolvió a las unidades. Un reintegro sale del saldo a favor de un abono: se registra desde el detalle del abono."
                />

                <PaymentsTabs
                    active="refunds"
                    pending={pending_requests}
                    canManageBank={can.manage_bank}
                />

                <DataTable
                    exportType="billing.refunds"
                    url={index().url}
                    rows={refunds}
                    columns={columns}
                    filters={filters}
                    rowKey={(refund) => refund.id}
                    searchPlaceholder="Buscar por motivo o referencia"
                    emptyMessage="Todavía no hay reintegros."
                    filteredMessage="Ningún reintegro coincide con la búsqueda."
                />
            </div>
        </>
    );
}

RefundsIndex.layout = {
    breadcrumbs: [
        { title: 'Abonos', href: payments() },
        { title: 'Reintegros', href: index() },
    ],
};
