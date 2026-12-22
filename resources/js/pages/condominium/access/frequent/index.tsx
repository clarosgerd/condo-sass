import { Head } from '@inertiajs/react';
import type { AuthorizedVisitor } from '@/components/access/authorized-visitor-dialog';
import { AuthorizedVisitorDialog } from '@/components/access/authorized-visitor-dialog';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable, useListing } from '@/components/data-table';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { index, store, update } from '@/routes/condominium/access/frequent';
import type { Option, Paginated } from '@/types';

type Row = AuthorizedVisitor & { host: string };

/**
 * P1 (ACC-11): las visitas frecuentes de todo el condominio, para la administración.
 */
export default function FrequentVisitors({
    visitors,
    filters,
    units,
    types,
}: {
    visitors: Paginated<Row>;
    filters: ListingFilters & { unit: number | null; status: string | null };
    units: { value: number; label: string }[];
    types: Option[];
}) {
    const { UnitLabel, unitLabel } = useTenant();
    const url = index().url;
    const apply = useListing(url, filters);

    const columns: Column<Row>[] = [
        {
            key: 'name',
            label: 'Persona',
            sortable: true,
            render: (row) => (
                <div className="min-w-40">
                    <div className="font-medium">{row.name}</div>
                    <div className="text-muted-foreground">
                        {row.type_label}
                    </div>
                </div>
            ),
        },
        {
            key: 'document',
            label: 'CI',
            sortable: true,
            render: (row) => row.document,
        },
        { key: 'unit', label: UnitLabel, render: (row) => row.unit ?? '—' },
        {
            key: 'schedule',
            label: 'Días y horario',
            render: (row) => row.schedule,
        },
        { key: 'plate', label: 'Placa', render: (row) => row.plate ?? '—' },
        { key: 'host', label: 'Cargó', render: (row) => row.host },
        {
            key: 'status',
            label: 'Estado',
            render: (row) => (
                <Badge variant={row.is_active ? 'default' : 'outline'}>
                    {row.is_active ? 'Activa' : 'Pausada'}
                </Badge>
            ),
        },
        {
            key: 'actions',
            label: '',
            render: (row) => (
                <AuthorizedVisitorDialog
                    // Al guardar vuelve a armar el formulario con lo guardado.
                    key={JSON.stringify(row)}
                    visitor={row}
                    action={update(row.id).url}
                    units={units}
                    types={types}
                    trigger={
                        <Button variant="ghost" size="sm">
                            Editar
                        </Button>
                    }
                />
            ),
        },
    ];

    return (
        <>
            <Head title="Visitas frecuentes" />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Visitas frecuentes"
                        description="Personal doméstico y quienes vienen seguido, con sus días y su horario. Las cargan los residentes o la administración."
                    />
                    <AuthorizedVisitorDialog
                        action={store().url}
                        units={units}
                        types={types}
                        trigger={<Button>Agregar</Button>}
                    />
                </div>

                <DataTable
                    url={url}
                    rows={visitors}
                    columns={columns}
                    filters={filters}
                    rowKey={(row) => row.id}
                    searchPlaceholder="Buscar por nombre, CI o placa"
                    emptyMessage="Todavía no hay visitas frecuentes."
                    filteredMessage="Ninguna coincide con el filtro."
                    filtered={filters.unit !== null || filters.status !== null}
                    toolbar={
                        <div className="flex flex-wrap items-center gap-2">
                            <NativeSelect
                                value={filters.unit ?? ''}
                                onChange={(event) =>
                                    apply({ unit: event.target.value })
                                }
                                className="w-52"
                                aria-label={UnitLabel}
                            >
                                <option value="">
                                    {`Cualquier ${unitLabel}`}
                                </option>
                                {units.map((unit) => (
                                    <option key={unit.value} value={unit.value}>
                                        {unit.label}
                                    </option>
                                ))}
                            </NativeSelect>
                            <NativeSelect
                                value={filters.status ?? ''}
                                onChange={(event) =>
                                    apply({ status: event.target.value })
                                }
                                className="w-52"
                                aria-label="Estado"
                            >
                                <option value="">Activas y pausadas</option>
                                <option value="active">Solo activas</option>
                                <option value="paused">Solo pausadas</option>
                            </NativeSelect>
                        </div>
                    }
                />
            </div>
        </>
    );
}

FrequentVisitors.layout = {
    breadcrumbs: [{ title: 'Visitas frecuentes', href: index() }],
};
