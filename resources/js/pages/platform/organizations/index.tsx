import { Head, Link } from '@inertiajs/react';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import Heading from '@/components/heading';
import { OrganizationStatusBadge } from '@/components/tenancy/organization-status-badge';
import { Button } from '@/components/ui/button';
import { formatNumber } from '@/lib/format';
import { create, edit, index } from '@/routes/platform/organizations';
import type { Organization, Paginated, PlanUsage } from '@/types';

type Row = Organization &
    PlanUsage & {
        condominiums_count: number;
        residents_count: number;
        users_count: number;
    };

type Totals = {
    organizations: number;
    suspended: number;
    condominiums: number;
    units: number;
    residents: number;
    exceeding: number;
};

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
        key: 'units',
        label: 'Viviendas',
        align: 'right',
        sortable: true,
        render: (organization) => (
            <span
                className={
                    organization.exceeds_plan
                        ? 'font-medium text-red-600 dark:text-red-400'
                        : undefined
                }
                title={organization.exceeds_plan ? 'Excede el plan' : undefined}
            >
                {formatNumber(organization.units_count)}
                {organization.max_units !== null &&
                    ` / ${formatNumber(organization.max_units)}`}
            </span>
        ),
    },
    {
        key: 'residents',
        label: 'Residentes',
        align: 'right',
        sortable: true,
        render: (organization) => formatNumber(organization.residents_count),
    },
    {
        key: 'users',
        label: 'Usuarios',
        align: 'right',
        sortable: true,
        render: (organization) => formatNumber(organization.users_count),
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

function Stat({
    label,
    value,
    hint,
    alert = false,
}: {
    label: string;
    value: number;
    hint?: string;
    alert?: boolean;
}) {
    return (
        <div className="rounded-lg border p-4">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd
                className={
                    alert
                        ? 'text-2xl font-semibold text-red-600 dark:text-red-400'
                        : 'text-2xl font-semibold'
                }
            >
                {formatNumber(value)}
            </dd>
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
        </div>
    );
}

export default function OrganizationsIndex({
    organizations,
    filters,
    totals,
}: {
    organizations: Paginated<Row>;
    filters: ListingFilters;
    totals: Totals;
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

                <dl className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5">
                    <Stat
                        label="Administradoras"
                        value={totals.organizations}
                        hint={
                            totals.suspended > 0
                                ? `${totals.suspended} suspendidas`
                                : undefined
                        }
                    />
                    <Stat label="Condominios" value={totals.condominiums} />
                    <Stat label="Viviendas" value={totals.units} />
                    <Stat label="Residentes" value={totals.residents} />
                    <Stat
                        label="Exceden su plan"
                        value={totals.exceeding}
                        alert={totals.exceeding > 0}
                    />
                </dl>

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
