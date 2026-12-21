import { Head, Link } from '@inertiajs/react';
import { ImageOff } from 'lucide-react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { durationLabel } from '@/lib/reservations';
import {
    create,
    edit,
    index,
} from '@/routes/condominium/reservations/amenities';
import type { Amenity } from '@/types';

export default function Amenities({
    amenities,
    can,
}: {
    amenities: Amenity[];
    can: { manage: boolean };
}) {
    return (
        <>
            <Head title="Áreas comunes" />

            <div className="max-w-5xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Áreas comunes"
                        description="Los lugares que se reservan y sus reglas. Una inactiva deja de ofrecerse, pero sus reservas se conservan."
                    />
                    {can.manage && (
                        <Button asChild>
                            <Link href={create()}>Nueva área</Link>
                        </Button>
                    )}
                </div>

                {amenities.length === 0 ? (
                    <p className="rounded-lg border border-dashed p-6 text-sm text-muted-foreground">
                        Todavía no hay áreas.
                        {can.manage &&
                            ' Cargá el salón, la piscina o la parrilla para empezar a recibir reservas.'}
                    </p>
                ) : (
                    <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {amenities.map((amenity) => (
                            <li
                                key={amenity.id}
                                data-amenity={amenity.name}
                                className="flex flex-col overflow-hidden rounded-lg border"
                            >
                                {amenity.photo_url ? (
                                    <img
                                        src={amenity.photo_url}
                                        alt=""
                                        className="aspect-video w-full object-cover"
                                    />
                                ) : (
                                    <div className="flex aspect-video w-full items-center justify-center bg-muted text-muted-foreground">
                                        <ImageOff className="size-6" />
                                    </div>
                                )}
                                <div className="flex flex-1 flex-col gap-2 p-4 text-sm">
                                    <div className="flex items-start justify-between gap-2">
                                        <h2 className="font-medium">
                                            {amenity.name}
                                        </h2>
                                        {!amenity.is_active && (
                                            <Badge variant="outline">
                                                Inactiva
                                            </Badge>
                                        )}
                                    </div>
                                    {amenity.description && (
                                        <p className="line-clamp-3 text-muted-foreground">
                                            {amenity.description}
                                        </p>
                                    )}
                                    <dl className="mt-auto grid gap-1 text-xs text-muted-foreground">
                                        <div>{amenity.schedule}</div>
                                        <div>
                                            De{' '}
                                            {durationLabel(amenity.min_minutes)}{' '}
                                            a{' '}
                                            {durationLabel(amenity.max_minutes)}
                                            {amenity.monthly_limit !== null &&
                                                ` · hasta ${amenity.monthly_limit} por mes por vivienda`}
                                        </div>
                                        <div>
                                            {amenity.requires_approval
                                                ? 'La administración aprueba cada pedido'
                                                : 'Se confirma sola si el horario está libre'}
                                        </div>
                                    </dl>
                                    {can.manage && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            className="self-start"
                                            asChild
                                        >
                                            <Link
                                                href={edit(amenity.id)}
                                                aria-label={`Editar ${amenity.name}`}
                                            >
                                                Editar
                                            </Link>
                                        </Button>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

Amenities.layout = {
    breadcrumbs: [{ title: 'Áreas comunes', href: index() }],
};
