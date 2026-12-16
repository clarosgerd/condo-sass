import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { create, index, show } from '@/routes/condominium/units';
import type { Option, Paginated, Unit } from '@/types';

type Row = Unit & { residents_count: number };

export default function UnitsIndex({
    units,
    filters,
    types,
    can,
}: {
    units: Paginated<Row>;
    filters: { q: string; type: string | null };
    types: Option[];
    can: { create: boolean };
}) {
    const { UnitLabelPlural, unitLabel, unitLabelPlural } = useTenant();
    const filtered = filters.q !== '' || filters.type !== null;

    return (
        <>
            <Head title={UnitLabelPlural} />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title={UnitLabelPlural}
                        description={`${units.total} en total.`}
                    />
                    {can.create && (
                        <Button asChild>
                            <Link href={create()}>Nueva {unitLabel}</Link>
                        </Button>
                    )}
                </div>

                <Form
                    {...index.form()}
                    className="flex flex-wrap items-end gap-3"
                >
                    <Input
                        name="q"
                        defaultValue={filters.q}
                        placeholder="Buscar por código o bloque"
                        className="w-64"
                        aria-label="Buscar"
                    />
                    <NativeSelect
                        name="type"
                        defaultValue={filters.type ?? ''}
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
                    <Button variant="outline">Filtrar</Button>
                    {filtered && (
                        <Button variant="ghost" asChild>
                            <Link href={index()}>Limpiar</Link>
                        </Button>
                    )}
                </Form>

                {units.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {filtered
                            ? 'Ninguna coincide con el filtro.'
                            : `Todavía no hay ${unitLabelPlural}.`}
                    </p>
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-2 font-medium">
                                        Código
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Bloque
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Piso
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Tipo
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Alícuota
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Residentes
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Estado
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {units.data.map((unit) => (
                                    <tr key={unit.id} className="border-t">
                                        <td className="px-4 py-2">
                                            <Link
                                                href={show(unit.id)}
                                                className="font-medium hover:underline"
                                            >
                                                {unit.code}
                                            </Link>
                                        </td>
                                        <td className="px-4 py-2">
                                            {unit.block ?? '—'}
                                        </td>
                                        <td className="px-4 py-2">
                                            {unit.floor ?? '—'}
                                        </td>
                                        <td className="px-4 py-2">
                                            {unit.type_label}
                                        </td>
                                        <td className="px-4 py-2 text-right">
                                            {unit.aliquot ?? '—'}
                                        </td>
                                        <td className="px-4 py-2 text-right">
                                            {unit.residents_count}
                                        </td>
                                        <td className="px-4 py-2">
                                            {unit.is_active ? (
                                                <Badge variant="secondary">
                                                    Activa
                                                </Badge>
                                            ) : (
                                                <Badge variant="outline">
                                                    Inactiva
                                                </Badge>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                {units.last_page > 1 && (
                    <div className="flex items-center justify-between text-sm text-muted-foreground">
                        <span>
                            Página {units.current_page} de {units.last_page}
                        </span>
                        <div className="flex gap-2">
                            {units.prev_page_url && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link
                                        href={units.prev_page_url}
                                        preserveScroll
                                    >
                                        Anterior
                                    </Link>
                                </Button>
                            )}
                            {units.next_page_url && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link
                                        href={units.next_page_url}
                                        preserveScroll
                                    >
                                        Siguiente
                                    </Link>
                                </Button>
                            )}
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}

UnitsIndex.layout = {
    breadcrumbs: [{ title: 'Unidades', href: index() }],
};
