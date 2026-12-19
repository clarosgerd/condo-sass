import { Head, Link } from '@inertiajs/react';
import UnitImportController from '@/actions/App/Modules/Tenancy/Http/Controllers/UnitImportController';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable, useListing } from '@/components/data-table';
import Heading from '@/components/heading';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatNumber } from '@/lib/format';
import { create, index, show } from '@/routes/condominium/units';
import type { Option, Paginated, PlanNotice, Unit } from '@/types';

type Row = Unit & { residents_count: number };

export default function UnitsIndex({
    units,
    filters,
    types,
    can,
    plan_notice,
}: {
    units: Paginated<Row>;
    filters: ListingFilters & { type: string | null };
    types: Option[];
    can: { create: boolean; import: boolean };
    plan_notice: PlanNotice | null;
}) {
    const { UnitLabelPlural, unitLabelPlural, newUnitLabel } = useTenant();
    const url = index().url;
    const apply = useListing(url, filters);

    const columns: Column<Row>[] = [
        {
            key: 'code',
            label: 'Código',
            sortable: true,
            render: (unit) => (
                <Link
                    href={show(unit.id)}
                    className="font-medium hover:underline"
                >
                    {unit.code}
                </Link>
            ),
        },
        {
            key: 'block',
            label: 'Bloque',
            sortable: true,
            render: (unit) => unit.block ?? '—',
        },
        { key: 'floor', label: 'Piso', render: (unit) => unit.floor ?? '—' },
        {
            key: 'type',
            label: 'Tipo',
            sortable: true,
            render: (unit) => unit.type_label,
        },
        {
            key: 'aliquot',
            label: 'Alícuota',
            align: 'right',
            render: (unit) => formatNumber(unit.aliquot, 5),
        },
        {
            key: 'residents',
            label: 'Residentes',
            align: 'right',
            sortable: true,
            render: (unit) => unit.residents_count,
        },
        {
            key: 'status',
            label: 'Estado',
            render: (unit) =>
                unit.is_active ? (
                    <Badge variant="secondary">Activa</Badge>
                ) : (
                    <Badge variant="outline">Inactiva</Badge>
                ),
        },
    ];

    return (
        <>
            <Head title={UnitLabelPlural} />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title={UnitLabelPlural}
                        description={`${units.total} en total.`}
                    />
                    <div className="flex gap-2">
                        {can.import && (
                            <Button variant="outline" asChild>
                                <Link href={UnitImportController.show()}>
                                    Importar
                                </Link>
                            </Button>
                        )}
                        {can.create && (
                            <Button asChild>
                                <Link href={create()}>{newUnitLabel}</Link>
                            </Button>
                        )}
                    </div>
                </div>

                {plan_notice && (
                    <Alert>
                        <AlertTitle>Superaste el plan contratado</AlertTitle>
                        <AlertDescription>
                            La administradora tiene{' '}
                            {formatNumber(plan_notice.units)} viviendas y el
                            plan {plan_notice.plan} cubre hasta{' '}
                            {formatNumber(plan_notice.max_units)}. Podés seguir
                            trabajando; hablá con la plataforma para cambiar de
                            plan.
                        </AlertDescription>
                    </Alert>
                )}

                <DataTable
                    url={url}
                    rows={units}
                    columns={columns}
                    filters={filters}
                    rowKey={(unit) => unit.id}
                    searchPlaceholder="Buscar por código o bloque"
                    emptyMessage={`Todavía no hay ${unitLabelPlural}.`}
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

UnitsIndex.layout = {
    breadcrumbs: [{ title: 'Unidades', href: index() }],
};
