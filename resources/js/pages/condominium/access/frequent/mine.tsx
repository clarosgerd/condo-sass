import { Head } from '@inertiajs/react';
import type { AuthorizedVisitor } from '@/components/access/authorized-visitor-dialog';
import { AuthorizedVisitorDialog } from '@/components/access/authorized-visitor-dialog';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    index,
    store,
    update,
} from '@/routes/condominium/access/frequent/mine';
import type { Option } from '@/types';

/**
 * P1 (ACC-11): el personal doméstico y las visitas frecuentes del residente.
 */
export default function MyFrequentVisitors({
    visitors,
    units,
    types,
}: {
    visitors: AuthorizedVisitor[];
    units: { value: number; label: string }[];
    types: Option[];
}) {
    return (
        <>
            <Head title="Mis visitas frecuentes" />

            <div className="max-w-4xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Mis visitas frecuentes"
                        description="Personal doméstico y quienes vienen seguido a tu casa, con sus días y su horario."
                    />
                    <AuthorizedVisitorDialog
                        action={store().url}
                        units={units}
                        types={types}
                        trigger={<Button>Agregar</Button>}
                    />
                </div>

                {visitors.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Todavía no agregaste a nadie.
                    </p>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {visitors.map((visitor) => (
                            <li
                                key={visitor.id}
                                className="flex items-start justify-between gap-3 px-4 py-3 text-sm"
                            >
                                <div className="min-w-0 space-y-1">
                                    <p className="flex flex-wrap items-center gap-2 font-medium break-words">
                                        {visitor.name}
                                        {!visitor.is_active && (
                                            <Badge variant="outline">
                                                Pausada
                                            </Badge>
                                        )}
                                    </p>
                                    <p className="text-muted-foreground">
                                        {[
                                            visitor.type_label,
                                            `CI ${visitor.document}`,
                                            units.length > 1
                                                ? visitor.unit
                                                : null,
                                            visitor.plate,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </p>
                                    <p className="text-muted-foreground">
                                        {visitor.schedule}
                                    </p>
                                </div>
                                <AuthorizedVisitorDialog
                                    // Al guardar vuelve a armar el formulario con lo guardado.
                                    key={JSON.stringify(visitor)}
                                    visitor={visitor}
                                    action={update(visitor.id).url}
                                    units={units}
                                    types={types}
                                    trigger={
                                        <Button variant="ghost" size="sm">
                                            Editar
                                        </Button>
                                    }
                                />
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

MyFrequentVisitors.layout = {
    breadcrumbs: [{ title: 'Mis visitas frecuentes', href: index() }],
};
