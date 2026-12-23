import { Head, Link } from '@inertiajs/react';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable, useListing } from '@/components/data-table';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';
import { indicators } from '@/routes/condominium/billing';
import { aging } from '@/routes/condominium/billing/reports';
import { show as statement } from '@/routes/condominium/billing/statements';
import type { Paginated } from '@/types';

type Bucket = { key: string; label: string };

type AgingRow = {
    unit_id: number;
    code: string;
    contact: string | null;
    buckets: Record<string, number>;
    total: number;
};

/** REP-03: los tramos viejos se marcan más fuerte; "por vencer" no es mora. */
function bucketClass(key: string, amount: number): string {
    if (amount === 0) {
        return 'text-muted-foreground';
    }

    return (
        {
            d60: 'text-orange-600 dark:text-orange-400',
            d90: 'text-red-600 dark:text-red-400',
            d90_plus: 'font-semibold text-red-700 dark:text-red-400',
        }[key] ?? ''
    );
}

export default function DebtAging({
    rows,
    totals,
    buckets,
    older_than,
    filters,
    accounts,
    today,
}: {
    rows: Paginated<AgingRow>;
    totals: Record<string, number>;
    buckets: Bucket[];
    older_than: { value: string; label: string }[];
    filters: ListingFilters & {
        account: number | null;
        older_than: string | null;
    };
    accounts: { value: number; label: string }[];
    today: string;
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const url = aging().url;
    const apply = useListing(url, filters);
    const money = (amount: number) =>
        amount === 0 ? '—' : formatMoney(amount, currency);

    const columns: Column<AgingRow>[] = [
        {
            key: 'code',
            label: 'Unidad',
            sortable: true,
            render: (row) => (
                <Link
                    href={statement(row.unit_id)}
                    className="font-medium hover:underline"
                    title="Ver estado de cuenta"
                >
                    {row.code}
                </Link>
            ),
        },
        {
            key: 'contact',
            label: 'Responsable de pago',
            render: (row) => row.contact ?? '—',
        },
        ...buckets.map((bucket): Column<AgingRow> => ({
            key: bucket.key,
            label: bucket.label,
            align: 'right',
            className: 'whitespace-nowrap tabular-nums',
            render: (row) => (
                <span
                    className={bucketClass(bucket.key, row.buckets[bucket.key])}
                >
                    {money(row.buckets[bucket.key])}
                </span>
            ),
        })),
        {
            key: 'total',
            label: 'Deuda total',
            sortable: true,
            align: 'right',
            className: 'whitespace-nowrap tabular-nums font-medium',
            render: (row) => formatMoney(row.total, currency),
        },
    ];

    return (
        <>
            <Head title="Antigüedad de la deuda" />

            <div className="space-y-6 p-4">
                <Heading
                    title="Antigüedad de la deuda"
                    description={`Lo que debe cada vivienda al ${formatDate(today)}, según los días desde el vencimiento de cada cargo. Ordenado por la deuda más vieja.`}
                />

                <dl className="grid gap-3 text-sm sm:grid-cols-3 lg:grid-cols-6">
                    {buckets.map((bucket) => (
                        <div
                            key={bucket.key}
                            className="rounded-lg border p-3"
                            data-aging-total={bucket.key}
                        >
                            <dt className="text-muted-foreground">
                                {bucket.label}
                            </dt>
                            <dd
                                className={cn(
                                    'text-base font-semibold tabular-nums',
                                    bucketClass(bucket.key, totals[bucket.key]),
                                )}
                            >
                                {formatMoney(totals[bucket.key], currency)}
                            </dd>
                        </div>
                    ))}
                    <div
                        className="rounded-lg border bg-muted/40 p-3"
                        data-aging-total="total"
                    >
                        <dt className="text-muted-foreground">Total</dt>
                        <dd className="text-base font-semibold tabular-nums">
                            {formatMoney(totals.total, currency)}
                        </dd>
                    </div>
                </dl>

                <DataTable
                    exportType="billing.debt-aging"
                    url={url}
                    rows={rows}
                    columns={columns}
                    filters={filters}
                    rowKey={(row) => row.unit_id}
                    searchPlaceholder="Buscar por unidad o responsable"
                    emptyMessage="Ninguna vivienda debe nada."
                    filteredMessage="Ninguna vivienda coincide con el filtro."
                    filtered={
                        filters.account !== null || filters.older_than !== null
                    }
                    toolbar={
                        <div className="flex flex-wrap gap-2">
                            <NativeSelect
                                value={filters.account ?? ''}
                                onChange={(event) =>
                                    apply({ account: event.target.value })
                                }
                                className="w-56"
                                aria-label="Cuenta"
                            >
                                <option value="">Todas las cuentas</option>
                                {accounts.map((account) => (
                                    <option
                                        key={account.value}
                                        value={account.value}
                                    >
                                        {account.label}
                                    </option>
                                ))}
                            </NativeSelect>
                            <NativeSelect
                                value={filters.older_than ?? ''}
                                onChange={(event) =>
                                    apply({ older_than: event.target.value })
                                }
                                className="w-56"
                                aria-label="Antigüedad"
                            >
                                <option value="">Toda la deuda</option>
                                {older_than.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    }
                />
            </div>
        </>
    );
}

DebtAging.layout = {
    breadcrumbs: [
        { title: 'Indicadores', href: indicators() },
        { title: 'Antigüedad de la deuda', href: aging() },
    ],
};
