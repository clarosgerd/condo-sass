import { Head, Link } from '@inertiajs/react';
import { ChartColumn } from 'lucide-react';
import { ChargesTabs } from '@/components/billing/charges-tabs';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable, useListing } from '@/components/data-table';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatMoney, formatNumber, formatPercent } from '@/lib/format';
import { monthLabel } from '@/lib/rates';
import { indicators } from '@/routes/condominium/billing';
import { summary } from '@/routes/condominium/billing/charges';
import { show } from '@/routes/condominium/billing/charges/summary';
import type { ChargeSummaryRow, Paginated } from '@/types';

const MONTHS = [
    'Enero',
    'Febrero',
    'Marzo',
    'Abril',
    'Mayo',
    'Junio',
    'Julio',
    'Agosto',
    'Septiembre',
    'Octubre',
    'Noviembre',
    'Diciembre',
];

export default function ChargesSummary({
    rows,
    filters,
    years,
    accounts,
}: {
    rows: Paginated<ChargeSummaryRow>;
    filters: ListingFilters & {
        year: number | null;
        month: number | null;
        account: number | null;
    };
    years: number[];
    accounts: { value: number; label: string }[];
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const url = summary().url;
    const apply = useListing(url, filters);

    const columns: Column<ChargeSummaryRow>[] = [
        {
            key: 'period',
            label: 'Período',
            sortable: true,
            render: (row) => (
                <Link
                    href={show({
                        account: row.account_id,
                        period: row.period,
                    })}
                    className="font-medium hover:underline"
                >
                    {monthLabel(row.period)}
                </Link>
            ),
        },
        { key: 'account', label: 'Cuenta', render: (row) => row.account },
        {
            key: 'units_up_to_date',
            label: 'Viviendas al día',
            align: 'right',
            render: (row) => formatNumber(row.units_up_to_date),
        },
        {
            key: 'units_unpaid',
            label: 'Viviendas impagas',
            sortable: true,
            align: 'right',
            render: (row) =>
                row.units_unpaid > 0 ? (
                    <Badge variant="destructive">
                        {formatNumber(row.units_unpaid)}
                    </Badge>
                ) : (
                    '0'
                ),
        },
        {
            key: 'total',
            label: 'Total por cobrar',
            sortable: true,
            align: 'right',
            render: (row) => formatMoney(row.total, currency),
        },
        {
            key: 'collected',
            label: 'Total cobrado',
            sortable: true,
            align: 'right',
            render: (row) => (
                <span>
                    {formatMoney(row.collected, currency)}{' '}
                    <span className="text-xs text-muted-foreground">
                        ({formatPercent(row.collected, row.total)})
                    </span>
                </span>
            ),
        },
        {
            key: 'balance',
            label: 'Saldo',
            sortable: true,
            align: 'right',
            render: (row) => formatMoney(row.balance, currency),
        },
        {
            key: 'recovered',
            label: 'Recuperación de mora',
            sortable: true,
            align: 'right',
            render: (row) => formatMoney(row.recovered, currency),
        },
    ];

    const select = (
        key: 'year' | 'month' | 'account',
        label: string,
        all: string,
        options: { value: number; label: string }[],
        width: string,
    ) => (
        <NativeSelect
            value={filters[key] ?? ''}
            onChange={(event) => apply({ [key]: event.target.value })}
            className={width}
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
            <Head title="Resumen de cargos" />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Cargos"
                        description="Por período y cuenta: cuántas viviendas están al día, cuánto hay por cobrar y cuánto se cobró. Recuperación de mora: lo cobrado después del vencimiento. Los cargos anulados no cuentan."
                    />
                    <Button variant="outline" asChild>
                        <Link
                            href={indicators({
                                query: {
                                    year: filters.year ?? undefined,
                                    month: filters.month ?? undefined,
                                    account: filters.account ?? undefined,
                                },
                            })}
                        >
                            <ChartColumn />
                            Ver indicadores
                        </Link>
                    </Button>
                </div>

                <ChargesTabs active="summary" />

                <DataTable
                    exportType="billing.charge-summary"
                    url={url}
                    rows={rows}
                    columns={columns}
                    filters={filters}
                    rowKey={(row) => row.key}
                    searchPlaceholder="Buscar por cuenta"
                    emptyMessage="Todavía no hay cargos."
                    filteredMessage="No hay cargos con ese filtro."
                    filtered={
                        filters.year !== null ||
                        filters.month !== null ||
                        filters.account !== null
                    }
                    toolbar={
                        <div className="flex flex-wrap gap-2">
                            {select(
                                'year',
                                'Año',
                                'Todos los años',
                                years.map((year) => ({
                                    value: year,
                                    label: String(year),
                                })),
                                'w-36',
                            )}
                            {select(
                                'month',
                                'Mes',
                                'Todos los meses',
                                MONTHS.map((name, i) => ({
                                    value: i + 1,
                                    label: name,
                                })),
                                'w-40',
                            )}
                            {select(
                                'account',
                                'Cuenta',
                                'Todas las cuentas',
                                accounts,
                                'w-56',
                            )}
                        </div>
                    }
                />
            </div>
        </>
    );
}

ChargesSummary.layout = {
    breadcrumbs: [{ title: 'Cargos', href: summary() }],
};
