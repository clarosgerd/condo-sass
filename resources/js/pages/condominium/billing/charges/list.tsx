import { Head, Link } from '@inertiajs/react';
import {
    ChargesTabs,
    chargeStatusVariant,
} from '@/components/billing/charges-tabs';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable, useListing } from '@/components/data-table';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatMoney } from '@/lib/format';
import { monthLabel } from '@/lib/rates';
import { list, show, summary } from '@/routes/condominium/billing/charges';
import individual from '@/routes/condominium/billing/charges/individual';
import type { ChargeListRow, Option, Paginated } from '@/types';

type NumberOption = { value: number; label: string };

export default function ChargesList({
    charges,
    filters,
    accounts,
    units,
    statuses,
    can,
}: {
    charges: Paginated<ChargeListRow>;
    filters: ListingFilters & {
        account: number | null;
        unit: number | null;
        status: string | null;
    };
    accounts: NumberOption[];
    units: NumberOption[];
    statuses: Option[];
    can: { create: boolean };
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const url = list().url;
    const apply = useListing(url, filters);

    const columns: Column<ChargeListRow>[] = [
        {
            key: 'unit',
            label: 'Unidad',
            render: (charge) => (
                <Link
                    href={show(charge.id)}
                    className="font-medium hover:underline"
                >
                    {charge.unit}
                </Link>
            ),
        },
        {
            key: 'concept',
            label: 'Concepto',
            render: (charge) => (
                <span
                    className={
                        charge.status === 'void'
                            ? 'text-muted-foreground line-through'
                            : undefined
                    }
                >
                    {charge.concept}
                    {charge.individual && (
                        <Badge variant="outline" className="ml-2">
                            Individual
                        </Badge>
                    )}
                </span>
            ),
        },
        {
            key: 'period',
            label: 'Período',
            sortable: true,
            render: (charge) => monthLabel(charge.period),
        },
        {
            key: 'amount',
            label: 'Monto',
            sortable: true,
            align: 'right',
            render: (charge) => formatMoney(charge.amount, currency),
        },
        {
            key: 'due_date',
            label: 'Vence',
            sortable: true,
            render: (charge) => formatDate(charge.due_date),
        },
        {
            key: 'status',
            label: 'Estado',
            render: (charge) => (
                <Badge variant={chargeStatusVariant(charge.status)}>
                    {charge.status_label}
                </Badge>
            ),
        },
    ];

    const select = (
        key: 'account' | 'unit' | 'status',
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
            <Head title="Cargos" />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Cargos"
                        description="Lo que debe cada unidad, de las generaciones y los cargos individuales. Un cargo anulado queda a la vista."
                    />
                    {can.create && (
                        <Button asChild>
                            <Link href={individual.create()}>
                                Cargo individual
                            </Link>
                        </Button>
                    )}
                </div>

                <ChargesTabs active="charges" />

                <DataTable
                    exportType="billing.charges"
                    url={url}
                    rows={charges}
                    columns={columns}
                    filters={filters}
                    rowKey={(charge) => charge.id}
                    searchPlaceholder="Buscar por concepto"
                    emptyMessage="Todavía no hay cargos."
                    filteredMessage="Ningún cargo coincide con el filtro."
                    filtered={
                        filters.account !== null ||
                        filters.unit !== null ||
                        filters.status !== null
                    }
                    toolbar={
                        <div className="flex flex-wrap gap-2">
                            {select(
                                'account',
                                'Cuenta',
                                'Todas las cuentas',
                                accounts,
                            )}
                            {select(
                                'unit',
                                'Unidad',
                                'Todas las unidades',
                                units,
                            )}
                            {select(
                                'status',
                                'Estado',
                                'Todos los estados',
                                statuses,
                            )}
                        </div>
                    }
                />
            </div>
        </>
    );
}

ChargesList.layout = {
    breadcrumbs: [
        { title: 'Cargos', href: summary() },
        { title: 'Todos los cargos', href: list() },
    ],
};
