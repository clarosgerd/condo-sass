import { Head, Link } from '@inertiajs/react';
import type {
    InviteDefaults,
    UnitOption,
} from '@/components/access/invite-dialog';
import { InviteDialog } from '@/components/access/invite-dialog';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable, useListing } from '@/components/data-table';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime, formatNumber } from '@/lib/format';
import { index, show, store } from '@/routes/condominium/access/guests';
import type { Option, Paginated } from '@/types';

type Row = {
    id: number;
    name: string;
    type_label: string;
    unit: string | null;
    host: string;
    valid_from: string;
    valid_until: string;
    max_uses: number;
    uses: number;
    status: string;
    status_label: string;
    can_open: boolean;
};

/**
 * O3 (ACC-09): las invitaciones vigentes del condominio. Solo se abren las de la administración: las
 * de los residentes no muestran el QR ni el código.
 */
export default function GuestInvitations({
    invitations,
    filters,
    units,
    types,
    defaults,
    max_uses,
}: {
    invitations: Paginated<Row>;
    filters: ListingFilters & { unit: number | null };
    units: UnitOption[];
    types: Option[];
    defaults: InviteDefaults;
    max_uses: number;
}) {
    const { UnitLabel, unitLabel, timezone } = useTenant();
    const url = index().url;
    const apply = useListing(url, filters);

    const columns: Column<Row>[] = [
        {
            key: 'name',
            label: 'Visita',
            sortable: true,
            render: (row) => (
                <div className="min-w-40">
                    {row.can_open ? (
                        <Link
                            href={show(row.id)}
                            className="font-medium underline underline-offset-4"
                        >
                            {row.name}
                        </Link>
                    ) : (
                        <span className="font-medium">{row.name}</span>
                    )}
                    <div className="text-muted-foreground">
                        {row.type_label}
                    </div>
                </div>
            ),
        },
        {
            key: 'unit',
            label: UnitLabel,
            render: (row) => row.unit ?? '—',
        },
        { key: 'host', label: 'Invita', render: (row) => row.host },
        {
            key: 'valid_from',
            label: 'Desde',
            sortable: true,
            className: 'whitespace-nowrap',
            render: (row) => formatDateTime(row.valid_from, timezone),
        },
        {
            key: 'valid_until',
            label: 'Hasta',
            sortable: true,
            className: 'whitespace-nowrap',
            render: (row) => formatDateTime(row.valid_until, timezone),
        },
        {
            key: 'uses',
            label: 'Ingresos',
            className: 'whitespace-nowrap',
            render: (row) =>
                `${formatNumber(row.uses)} de ${formatNumber(row.max_uses)}`,
        },
        {
            key: 'status',
            label: 'Estado',
            render: (row) => (
                <Badge
                    variant={row.status === 'active' ? 'default' : 'secondary'}
                >
                    {row.status_label}
                </Badge>
            ),
        },
    ];

    return (
        <>
            <Head title="Invitaciones" />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Invitaciones"
                        description="Las vigentes y programadas de todo el condominio. El QR y el código de las de un residente los tiene solo quien invitó."
                    />
                    <InviteDialog
                        action={store().url}
                        units={units}
                        types={types}
                        defaults={defaults}
                        maxUses={max_uses}
                    />
                </div>

                <DataTable
                    url={url}
                    rows={invitations}
                    columns={columns}
                    filters={filters}
                    rowKey={(row) => row.id}
                    searchPlaceholder="Buscar por nombre"
                    emptyMessage="No hay invitaciones vigentes."
                    filteredMessage="Ninguna invitación coincide con el filtro."
                    filtered={filters.unit !== null}
                    toolbar={
                        <NativeSelect
                            value={filters.unit ?? ''}
                            onChange={(event) =>
                                apply({ unit: event.target.value })
                            }
                            className="w-52"
                            aria-label={UnitLabel}
                        >
                            <option value="">{`Cualquier ${unitLabel}`}</option>
                            {units.map((unit) => (
                                <option key={unit.value} value={unit.value}>
                                    {unit.label}
                                </option>
                            ))}
                        </NativeSelect>
                    }
                />
            </div>
        </>
    );
}

GuestInvitations.layout = {
    breadcrumbs: [{ title: 'Invitaciones', href: index() }],
};
