import { Head, Link, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { create, edit, index } from '@/routes/platform/utility-providers';
import type {
    UtilityProviderOptions,
    UtilityProviderRow,
} from '@/types/utilities';

type Filters = { ciudad: string | null; servicio: string | null };

/**
 * SC2 (doc 23): el catálogo de empresas de luz, agua y gas de la plataforma. Vale para todos los
 * condominios; las de la ciudad de cada uno se le ofrecen primero en Medidores.
 */
export default function UtilityProvidersIndex({
    providers,
    filters,
    options,
}: {
    providers: UtilityProviderRow[];
    filters: Filters;
    options: UtilityProviderOptions;
}) {
    const filter = (key: keyof Filters, value: string) =>
        router.get(
            index().url,
            { ...filters, [key]: value === '' ? undefined : value },
            { replace: true, preserveScroll: true },
        );

    return (
        <>
            <Head title="Empresas de servicios" />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Empresas de servicios"
                        description="Las empresas de luz, agua y gas que se eligen en los medidores de cada condominio. Una en uso no se borra: se desactiva."
                    />
                    <Button asChild>
                        <Link href={create()}>Nueva empresa</Link>
                    </Button>
                </div>

                <div className="flex flex-wrap gap-3">
                    <NativeSelect
                        aria-label="Ciudad"
                        className="w-48"
                        value={filters.ciudad ?? ''}
                        onChange={(event) =>
                            filter('ciudad', event.target.value)
                        }
                    >
                        <option value="">Todas las ciudades</option>
                        {options.cities.map((city) => (
                            <option key={city.value} value={city.value}>
                                {city.label}
                            </option>
                        ))}
                    </NativeSelect>
                    <NativeSelect
                        aria-label="Servicio"
                        className="w-48"
                        value={filters.servicio ?? ''}
                        onChange={(event) =>
                            filter('servicio', event.target.value)
                        }
                    >
                        <option value="">Todos los servicios</option>
                        {options.services.map((service) => (
                            <option key={service.value} value={service.value}>
                                {service.label}
                            </option>
                        ))}
                    </NativeSelect>
                </div>

                {providers.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No hay empresas con ese filtro.
                    </p>
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-4 py-2 font-medium">
                                        Empresa
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Servicio
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Ciudad
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        NIT
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Nro. de suministro
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Estado
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {providers.map((provider) => (
                                    <tr key={provider.id}>
                                        <td className="px-4 py-2">
                                            <Link
                                                href={edit(provider.id)}
                                                className="font-medium hover:underline"
                                            >
                                                {provider.name}
                                            </Link>
                                            <div className="text-xs text-muted-foreground">
                                                {provider.legal_name}
                                            </div>
                                        </td>
                                        <td className="px-4 py-2">
                                            {provider.service_label} (
                                            {provider.unit === 'm3'
                                                ? 'm³'
                                                : provider.unit}
                                            )
                                        </td>
                                        <td className="px-4 py-2">
                                            {provider.city_label}
                                        </td>
                                        <td className="px-4 py-2">
                                            {provider.nit ?? '—'}
                                        </td>
                                        <td className="px-4 py-2">
                                            {provider.supply_label}
                                        </td>
                                        <td className="px-4 py-2">
                                            <Badge
                                                variant={
                                                    provider.is_active
                                                        ? 'secondary'
                                                        : 'outline'
                                                }
                                            >
                                                {provider.is_active
                                                    ? 'Activa'
                                                    : 'Desactivada'}
                                            </Badge>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </>
    );
}

UtilityProvidersIndex.layout = {
    breadcrumbs: [{ title: 'Empresas de servicios', href: index() }],
};
