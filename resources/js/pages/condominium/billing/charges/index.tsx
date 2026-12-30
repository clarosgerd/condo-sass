import { Head, Link } from '@inertiajs/react';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable, useListing } from '@/components/data-table';
import { ChargesTabs } from '@/components/billing/charges-tabs';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import {
    formatDate,
    formatDateTime,
    formatMoney,
    formatNumber,
} from '@/lib/format';
import { monthLabel } from '@/lib/rates';
import {
    consumption,
    create,
    index,
    summary,
} from '@/routes/condominium/billing/charges';
import extraordinary from '@/routes/condominium/billing/charges/extraordinary';
import individual from '@/routes/condominium/billing/charges/individual';
import { show } from '@/routes/condominium/billing/charges/batches';
import type { ChargeBatch, Paginated } from '@/types';

export default function ChargesIndex({
    batches,
    filters,
    accounts,
    can,
}: {
    batches: Paginated<ChargeBatch>;
    filters: ListingFilters & { account: number | null };
    accounts: { value: number; label: string }[];
    can: { create: boolean };
}) {
    const { tenant, hasFeature } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const url = index().url;
    const apply = useListing(url, filters);

    const columns: Column<ChargeBatch>[] = [
        {
            key: 'period',
            label: 'Período',
            sortable: true,
            render: (batch) => (
                <Link
                    href={show(batch.id)}
                    className="font-medium hover:underline"
                >
                    {monthLabel(batch.period)}
                </Link>
            ),
        },
        {
            key: 'account',
            label: 'Cuenta',
            render: (batch) => (
                <div>
                    <div>{`${batch.account.code} · ${batch.account.name}`}</div>
                    {batch.concept && (
                        <div className="text-xs text-muted-foreground">
                            Extraordinaria: {batch.concept}
                            {batch.due_date &&
                                ` · vence el ${formatDate(batch.due_date)}`}
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'charges_count',
            label: 'Cargos',
            align: 'right',
            render: (batch) => formatNumber(batch.charges_count),
        },
        {
            key: 'total',
            label: 'Total',
            align: 'right',
            render: (batch) => formatMoney(batch.total, currency),
        },
        {
            key: 'created_at',
            label: 'Generado',
            sortable: true,
            render: (batch) => (
                <span className="text-muted-foreground">
                    {formatDateTime(batch.created_at, tenant?.timezone)}
                    {batch.generated_by ? ` · ${batch.generated_by}` : ''}
                </span>
            ),
        },
    ];

    return (
        <>
            <Head title="Cargos" />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Cargos"
                        description="Cada generación crea los cargos de una cuenta para un período, con la tarifa vigente. Repetirla no duplica."
                    />
                    {can.create && (
                        <div className="flex gap-2">
                            <Button variant="outline" asChild>
                                <Link href={individual.create()}>
                                    Cargo individual
                                </Link>
                            </Button>
                            <Button variant="outline" asChild>
                                <Link href={extraordinary.create()}>
                                    Cuota extraordinaria
                                </Link>
                            </Button>
                            {hasFeature('utilities') && (
                                <Button variant="outline" asChild>
                                    <Link href={consumption()}>
                                        Cargar consumos
                                    </Link>
                                </Button>
                            )}
                            <Button asChild>
                                <Link href={create()}>Generar cargos</Link>
                            </Button>
                        </div>
                    )}
                </div>

                <ChargesTabs active="batches" />

                <DataTable
                    exportType="billing.charge-batches"
                    url={url}
                    rows={batches}
                    columns={columns}
                    filters={filters}
                    rowKey={(batch) => batch.id}
                    searchPlaceholder="Buscar por cuenta o concepto"
                    emptyMessage="Todavía no se generaron cargos."
                    filteredMessage="No hay cargos generados de esa cuenta."
                    filtered={filters.account !== null}
                    toolbar={
                        <NativeSelect
                            value={filters.account ?? ''}
                            onChange={(event) =>
                                apply({ account: event.target.value })
                            }
                            className="w-64"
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
                    }
                />
            </div>
        </>
    );
}

ChargesIndex.layout = {
    breadcrumbs: [
        { title: 'Cargos', href: summary() },
        { title: 'Generaciones', href: index() },
    ],
};
