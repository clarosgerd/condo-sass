import { Head, Link } from '@inertiajs/react';
import AccountImportController from '@/actions/App/Modules/Billing/Http/Controllers/AccountImportController';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable, useListing } from '@/components/data-table';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { create, edit, index } from '@/routes/condominium/billing/accounts';
import type { Account, Option, Paginated } from '@/types';

type Row = Account & { can_update: boolean };

export default function AccountsIndex({
    accounts,
    filters,
    types,
    can,
}: {
    accounts: Paginated<Row>;
    filters: ListingFilters & { type: string | null };
    types: Option[];
    can: { create: boolean; import: boolean };
}) {
    const url = index().url;
    const apply = useListing(url, filters);

    const columns: Column<Row>[] = [
        {
            key: 'code',
            label: 'Código',
            sortable: true,
            render: (account) =>
                account.can_update ? (
                    <Link
                        href={edit(account.id)}
                        className="font-medium hover:underline"
                    >
                        {account.code}
                    </Link>
                ) : (
                    <span className="font-medium">{account.code}</span>
                ),
        },
        {
            key: 'name',
            label: 'Nombre',
            sortable: true,
            render: (account) => (
                <span className="flex items-center gap-2">
                    {account.name}
                    {account.is_system && (
                        <Badge variant="outline">Sistema</Badge>
                    )}
                </span>
            ),
        },
        {
            key: 'type',
            label: 'Tipo',
            sortable: true,
            render: (account) => account.type_label,
        },
        {
            key: 'status',
            label: 'Estado',
            render: (account) =>
                account.is_active ? (
                    <Badge variant="secondary">Activa</Badge>
                ) : (
                    <Badge variant="outline">Inactiva</Badge>
                ),
        },
    ];

    return (
        <>
            <Head title="Cuentas" />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Cuentas"
                        description="Clasifican tarifas, cargos y abonos. Las del sistema no se borran."
                    />
                    <div className="flex gap-2">
                        {can.import && (
                            <Button variant="outline" asChild>
                                <Link href={AccountImportController.show()}>
                                    Importar
                                </Link>
                            </Button>
                        )}
                        {can.create && (
                            <Button asChild>
                                <Link href={create()}>Nueva cuenta</Link>
                            </Button>
                        )}
                    </div>
                </div>

                <DataTable
                    exportType="billing.accounts"
                    url={url}
                    rows={accounts}
                    columns={columns}
                    filters={filters}
                    rowKey={(account) => account.id}
                    searchPlaceholder="Buscar por código o nombre"
                    emptyMessage="Todavía no hay cuentas."
                    filteredMessage="Ninguna coincide con el filtro."
                    filtered={filters.type !== null}
                    toolbar={
                        <NativeSelect
                            value={filters.type ?? ''}
                            onChange={(event) =>
                                apply({ type: event.target.value })
                            }
                            className="w-48"
                            aria-label="Tipo"
                        >
                            <option value="">Todos los tipos</option>
                            {types.map((type) => (
                                <option key={type.value} value={type.value}>
                                    {type.label}
                                </option>
                            ))}
                        </NativeSelect>
                    }
                />
            </div>
        </>
    );
}

AccountsIndex.layout = {
    breadcrumbs: [{ title: 'Cuentas', href: index() }],
};
