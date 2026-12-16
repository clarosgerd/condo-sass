import { Head, Link } from '@inertiajs/react';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import Heading from '@/components/heading';
import { OrganizationStatusBadge } from '@/components/tenancy/organization-status-badge';
import { Button } from '@/components/ui/button';
import { create, edit, index } from '@/routes/platform/organizations';
import type { Organization, Paginated } from '@/types';

type Row = Organization & { condominiums_count: number };

const columns: Column<Row>[] = [
    {
        key: 'name',
        label: 'Nombre',
        sortable: true,
        render: (organization) => (
            <Link
                href={edit(organization.id)}
                className="font-medium hover:underline"
            >
                {organization.name}
            </Link>
        ),
    },
    {
        key: 'country',
        label: 'País',
        sortable: true,
        render: (organization) => organization.country,
    },
    {
        key: 'plan',
        label: 'Plan',
        render: (organization) => organization.plan ?? '—',
    },
    {
        key: 'condominiums',
        label: 'Condominios',
        align: 'right',
        sortable: true,
        render: (organization) => organization.condominiums_count,
    },
    {
        key: 'status',
        label: 'Estado',
        sortable: true,
        render: (organization) => (
            <OrganizationStatusBadge status={organization.status} />
        ),
    },
];

export default function OrganizationsIndex({
    organizations,
    filters,
}: {
    organizations: Paginated<Row>;
    filters: ListingFilters;
}) {
    return (
        <>
            <Head title="Administradoras" />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Administradoras"
                        description="Empresas que administran condominios en la plataforma."
                    />
                    <Button asChild>
                        <Link href={create()}>Nueva administradora</Link>
                    </Button>
                </div>

                <DataTable
                    url={index().url}
                    rows={organizations}
                    columns={columns}
                    filters={filters}
                    rowKey={(organization) => organization.id}
                    searchPlaceholder="Buscar por nombre o correo"
                    emptyMessage="Todavía no hay administradoras."
                />
            </div>
        </>
    );
}

OrganizationsIndex.layout = {
    breadcrumbs: [{ title: 'Administradoras', href: index() }],
};
