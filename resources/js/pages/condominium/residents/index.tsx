import { Head, Link } from '@inertiajs/react';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable, useListing } from '@/components/data-table';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate } from '@/lib/format';
import { index } from '@/routes/condominium/residents';
import { show } from '@/routes/condominium/units';
import type { Option, Paginated, Resident } from '@/types';

type Row = Resident & { unit: { id: number; code: string } };

export default function ResidentsIndex({
    residents,
    filters,
    relations,
}: {
    residents: Paginated<Row>;
    filters: ListingFilters & { relation: string | null };
    relations: Option[];
}) {
    const { UnitLabel, unitLabel } = useTenant();
    const url = index().url;
    const apply = useListing(url, filters);

    const columns: Column<Row>[] = [
        {
            key: 'name',
            label: 'Nombre',
            sortable: true,
            render: (resident) => (
                <div>
                    <div className="font-medium">{resident.name}</div>
                    <div className="text-muted-foreground">
                        {resident.email}
                    </div>
                </div>
            ),
        },
        {
            key: 'unit',
            label: UnitLabel,
            sortable: true,
            render: (resident) => (
                <Link
                    href={show(resident.unit.id)}
                    className="font-medium hover:underline"
                >
                    {resident.unit.code}
                </Link>
            ),
        },
        {
            key: 'relation',
            label: 'Relación',
            sortable: true,
            render: (resident) => (
                <div className="flex flex-wrap items-center gap-1">
                    {resident.relation_label}
                    {resident.is_primary && (
                        <Badge variant="secondary">Principal</Badge>
                    )}
                    {resident.is_billing_contact && (
                        <Badge variant="outline">Facturación</Badge>
                    )}
                </div>
            ),
        },
        {
            key: 'since',
            label: 'Desde',
            sortable: true,
            render: (resident) => formatDate(resident.since),
        },
    ];

    return (
        <>
            <Head title="Residentes" />

            <div className="space-y-6 p-4">
                <Heading
                    title="Residentes"
                    description={`${residents.total} en total. Para editarlos entrá a su ${unitLabel}.`}
                />

                <DataTable
                    url={url}
                    rows={residents}
                    columns={columns}
                    filters={filters}
                    rowKey={(resident) => resident.id}
                    searchPlaceholder={`Buscar por nombre, correo o ${unitLabel}`}
                    emptyMessage="Todavía no hay residentes."
                    filtered={filters.relation !== null}
                    toolbar={
                        <NativeSelect
                            value={filters.relation ?? ''}
                            onChange={(event) =>
                                apply({ relation: event.target.value })
                            }
                            className="w-48"
                            aria-label="Relación"
                        >
                            <option value="">Todas las relaciones</option>
                            {relations.map((relation) => (
                                <option
                                    key={relation.value}
                                    value={relation.value}
                                >
                                    {relation.label}
                                </option>
                            ))}
                        </NativeSelect>
                    }
                />
            </div>
        </>
    );
}

ResidentsIndex.layout = {
    breadcrumbs: [{ title: 'Residentes', href: index() }],
};
