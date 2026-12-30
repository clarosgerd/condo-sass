import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable, useListing } from '@/components/data-table';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index as expenses } from '@/routes/condominium/billing/expenses';
import { create, edit, index } from '@/routes/condominium/billing/suppliers';
import type { Paginated, Supplier } from '@/types';

type SupplierRow = Supplier & { expenses_count: number };

export default function SuppliersIndex({
    suppliers,
    filters,
    can,
}: {
    suppliers: Paginated<SupplierRow>;
    filters: ListingFilters & { status: 'active' | 'inactive' | null };
    can: { create: boolean };
}) {
    const url = index().url;
    const apply = useListing(url, filters);

    const columns: Column<SupplierRow>[] = [
        {
            key: 'name',
            label: 'Nombre',
            sortable: true,
            render: (row) =>
                can.create ? (
                    <Link
                        href={edit(row.id)}
                        className="font-medium hover:underline"
                    >
                        {row.name}
                    </Link>
                ) : (
                    <span className="font-medium">{row.name}</span>
                ),
        },
        { key: 'nit', label: 'NIT', render: (row) => row.nit ?? '—' },
        {
            key: 'contact',
            label: 'Contacto',
            render: (row) =>
                [row.contact_name, row.phone, row.email]
                    .filter(Boolean)
                    .join(' · ') || '—',
        },
        {
            key: 'expenses_count',
            label: 'Egresos',
            sortable: true,
            align: 'right',
            render: (row) =>
                row.expenses_count > 0 ? (
                    <Link
                        href={expenses({ query: { supplier: row.id } })}
                        className="hover:underline"
                    >
                        {row.expenses_count}
                    </Link>
                ) : (
                    '—'
                ),
        },
        {
            key: 'status',
            label: '',
            render: (row) => (
                <div className="flex flex-wrap gap-1">
                    {row.recommended && row.is_active && (
                        <Badge variant="secondary">Recomendado</Badge>
                    )}
                    {!row.is_active && (
                        <Badge variant="outline">Inactivo</Badge>
                    )}
                </div>
            ),
        },
    ];

    return (
        <>
            <Head title="Proveedores" />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Proveedores"
                        description="Las empresas y personas a las que el condominio les paga. Se eligen al registrar un egreso."
                    />
                    {can.create && (
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                Nuevo proveedor
                            </Link>
                        </Button>
                    )}
                </div>

                <DataTable
                    exportType="billing.suppliers"
                    url={url}
                    rows={suppliers}
                    columns={columns}
                    filters={filters}
                    rowKey={(row) => row.id}
                    searchPlaceholder="Buscar por nombre, NIT o contacto"
                    emptyMessage="Todavía no hay proveedores."
                    filteredMessage="Ningún proveedor coincide con el filtro."
                    filtered={filters.status !== null}
                    toolbar={
                        <NativeSelect
                            value={filters.status ?? ''}
                            onChange={(event) =>
                                apply({ status: event.target.value })
                            }
                            className="w-40"
                            aria-label="Estado"
                        >
                            <option value="">Todos</option>
                            <option value="active">Activos</option>
                            <option value="inactive">Inactivos</option>
                        </NativeSelect>
                    }
                />
            </div>
        </>
    );
}

SuppliersIndex.layout = {
    breadcrumbs: [{ title: 'Proveedores', href: index() }],
};
