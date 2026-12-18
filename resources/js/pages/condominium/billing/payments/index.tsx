import { Head, Link } from '@inertiajs/react';
import type { Column, ListingFilters } from '@/components/data-table';
import { PaymentsTabs } from '@/components/billing/payments-tabs';
import { DataTable, useListing } from '@/components/data-table';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatMoney } from '@/lib/format';
import { create, index, show } from '@/routes/condominium/billing/payments';
import type { Option, Paginated, PaymentRow } from '@/types';

type NumberOption = { value: number; label: string };

export default function PaymentsIndex({
    payments,
    filters,
    units,
    methods,
    can,
    pending_requests,
}: {
    payments: Paginated<PaymentRow>;
    filters: ListingFilters & { unit: number | null; method: string | null };
    units: NumberOption[];
    methods: Option[];
    can: { create: boolean; manage_bank: boolean };
    pending_requests: number;
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const url = index().url;
    const apply = useListing(url, filters);

    const columns: Column<PaymentRow>[] = [
        {
            key: 'receipt_number',
            label: 'Recibo',
            sortable: true,
            render: (payment) => (
                <Link
                    href={show(payment.id)}
                    className="font-medium tabular-nums hover:underline"
                >
                    N.º {payment.receipt_number}
                </Link>
            ),
        },
        {
            key: 'paid_on',
            label: 'Fecha',
            sortable: true,
            render: (payment) => formatDate(payment.paid_on),
        },
        { key: 'unit', label: 'Unidad', render: (payment) => payment.unit },
        {
            key: 'method',
            label: 'Forma de pago',
            render: (payment) => payment.method_label,
        },
        {
            key: 'reference',
            label: 'Referencia',
            render: (payment) => (
                <span className="text-muted-foreground">
                    {payment.reference ?? '—'}
                </span>
            ),
        },
        {
            key: 'amount',
            label: 'Monto',
            sortable: true,
            align: 'right',
            render: (payment) => formatMoney(payment.amount, currency),
        },
        {
            key: 'unallocated',
            label: 'A favor',
            align: 'right',
            render: (payment) =>
                payment.unallocated > 0
                    ? formatMoney(payment.unallocated, currency)
                    : '—',
        },
    ];

    const select = (
        key: 'unit' | 'method',
        label: string,
        all: string,
        options: (NumberOption | Option)[],
    ) => (
        <NativeSelect
            value={filters[key] ?? ''}
            onChange={(event) => apply({ [key]: event.target.value })}
            className="w-48"
            aria-label={label}
        >
            <option value="">{all}</option>
            {options.map((option) => (
                <option key={option.value} value={option.value}>
                    {option.label}
                </option>
            ))}
        </NativeSelect>
    );

    return (
        <>
            <Head title="Abonos" />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Abonos"
                        description="Los últimos abonos registrados, con su recibo. Lo que sobra de un abono queda a favor de la unidad."
                    />
                    {can.create && (
                        <Button asChild>
                            <Link href={create()}>Registrar abono</Link>
                        </Button>
                    )}
                </div>

                <PaymentsTabs
                    active="payments"
                    pending={pending_requests}
                    canManageBank={can.manage_bank}
                />

                <DataTable
                    exportType="billing.payments"
                    url={url}
                    rows={payments}
                    columns={columns}
                    filters={filters}
                    rowKey={(payment) => payment.id}
                    searchPlaceholder="Buscar por referencia"
                    emptyMessage="Todavía no hay abonos."
                    filteredMessage="Ningún abono coincide con el filtro."
                    filtered={filters.unit !== null || filters.method !== null}
                    toolbar={
                        <div className="flex flex-wrap gap-2">
                            {select(
                                'unit',
                                'Unidad',
                                'Todas las unidades',
                                units,
                            )}
                            {select(
                                'method',
                                'Forma de pago',
                                'Todas las formas',
                                methods,
                            )}
                        </div>
                    }
                />
            </div>
        </>
    );
}

PaymentsIndex.layout = {
    breadcrumbs: [{ title: 'Abonos', href: index() }],
};
