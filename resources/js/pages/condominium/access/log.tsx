import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { EditNotes } from '@/components/access/edit-notes';
import type { VisitPhoto } from '@/components/access/visit-photos';
import { VisitPhotos } from '@/components/access/visit-photos';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable, useListing } from '@/components/data-table';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime } from '@/lib/format';
import { log } from '@/routes/condominium/access';
import { photos as photoSettingsRoute } from '@/routes/condominium/access/settings';
import type { Paginated } from '@/types';

type LogVisit = {
    id: number;
    entered_at: string;
    exited_at: string | null;
    document: string | null;
    name: string | null;
    type_label: string;
    unit: string | null;
    plate: string | null;
    access_point: string;
    notes: string | null;
    restricted: boolean;
    invited: boolean;
    frequent: boolean;
    off_schedule: boolean;
    registrar: string | null;
    can_edit_notes: boolean;
    /** FV1: null si quien mira no puede verlas. */
    photos: VisitPhoto[] | null;
};

type Option = { value: number | string; label: string };

type LogFilters = ListingFilters & {
    from: string;
    to: string;
    unit: number | null;
    type: string | null;
    plate: string | null;
    point: number | null;
    status: string | null;
    origin: string | null;
};

/**
 * M1 (ACC-06): la bitácora de portería. Filtros, búsqueda y exportación van al servidor
 * (App\Modules\Access\Listings\VisitLog), así el archivo sale igual que la pantalla.
 */
export default function VisitLogPage({
    visits,
    filters,
    units,
    types,
    points,
    photo_kinds,
    photo_settings,
}: {
    visits: Paginated<LogVisit>;
    filters: LogFilters;
    units: Option[];
    types: Option[];
    points: Option[];
    photo_kinds: Option[];
    photo_settings: { days: number; max_days: number; can_update: boolean };
}) {
    const { UnitLabel, unitLabel, timezone } = useTenant();
    const url = log().url;
    const apply = useListing(url, filters);
    const [plate, setPlate] = useState(filters.plate ?? '');

    const columns: Column<LogVisit>[] = [
        {
            key: 'entered_at',
            label: 'Entrada',
            sortable: true,
            className: 'whitespace-nowrap',
            render: (visit) => formatDateTime(visit.entered_at, timezone),
        },
        {
            key: 'exited_at',
            label: 'Salida',
            sortable: true,
            className: 'whitespace-nowrap',
            render: (visit) =>
                visit.exited_at ? (
                    formatDateTime(visit.exited_at, timezone)
                ) : (
                    <Badge variant="secondary">Adentro</Badge>
                ),
        },
        {
            key: 'who',
            label: 'Visita',
            render: (visit) => (
                <div className="min-w-40">
                    <div className="flex items-center gap-2 font-medium">
                        {visit.name ?? visit.document}
                        {visit.restricted && (
                            <Badge variant="destructive">Restringido</Badge>
                        )}
                        {visit.invited && (
                            <Badge variant="secondary">Con invitación</Badge>
                        )}
                        {visit.off_schedule ? (
                            <Badge variant="outline">Fuera de horario</Badge>
                        ) : (
                            visit.frequent && (
                                <Badge variant="secondary">Frecuente</Badge>
                            )
                        )}
                    </div>
                    <div className="text-muted-foreground">
                        {[visit.name ? visit.document : null, visit.type_label]
                            .filter(Boolean)
                            .join(' · ')}
                    </div>
                </div>
            ),
        },
        {
            key: 'unit',
            label: UnitLabel,
            render: (visit) => visit.unit ?? '—',
        },
        {
            key: 'plate',
            label: 'Placa',
            render: (visit) => visit.plate ?? '—',
        },
        {
            key: 'access_point',
            label: 'Punto',
            render: (visit) => visit.access_point,
        },
        {
            key: 'notes',
            label: 'Observaciones',
            render: (visit) => (
                <div className="flex items-center gap-1 text-muted-foreground">
                    <span className="whitespace-pre-line">
                        {visit.notes ?? '—'}
                    </span>
                    <VisitPhotos visit={visit} kinds={photo_kinds} />
                    {visit.can_edit_notes && <EditNotes visit={visit} />}
                </div>
            ),
        },
        {
            key: 'registrar',
            label: 'Registró',
            render: (visit) => visit.registrar ?? '—',
        },
    ];

    const select = (
        key: 'unit' | 'type' | 'point' | 'status' | 'origin',
        label: string,
        all: string,
        options: Option[],
    ) => (
        <NativeSelect
            value={filters[key] ?? ''}
            onChange={(event) => apply({ [key]: event.target.value })}
            className="w-52"
            aria-label={label}
        >
            <option value="">{all}</option>
            {options.map((option) => (
                <option key={option.value} value={option.value}>
                    {option.label}
                </option>
            ))}
        </NativeSelect>
    );

    const applyPlate = () => {
        if (plate.trim() !== (filters.plate ?? '')) {
            apply({ plate: plate.trim() });
        }
    };

    return (
        <>
            <Head title="Bitácora" />

            <div className="space-y-6 p-4">
                <Heading
                    title="Bitácora de portería"
                    description="Todos los ingresos y salidas. Sin filtro muestra los últimos 3 días; la exportación sale con los mismos filtros."
                />

                <PhotoSettings settings={photo_settings} />

                <DataTable
                    exportType="access.visits"
                    url={url}
                    rows={visits}
                    columns={columns}
                    filters={filters}
                    rowKey={(visit) => visit.id}
                    searchPlaceholder="Buscar por CI, nombre, placa u observaciones"
                    emptyMessage="No hay ingresos en esas fechas."
                    filteredMessage="Ningún ingreso coincide con el filtro."
                    filtered={
                        filters.unit !== null ||
                        filters.type !== null ||
                        filters.plate !== null ||
                        filters.point !== null ||
                        filters.status !== null ||
                        filters.origin !== null
                    }
                    toolbar={
                        <div className="flex flex-wrap items-center gap-2">
                            <Input
                                type="date"
                                value={filters.from}
                                max={filters.to}
                                onChange={(event) =>
                                    event.target.value &&
                                    apply({ from: event.target.value })
                                }
                                className="w-40"
                                aria-label="Desde"
                            />
                            <Input
                                type="date"
                                value={filters.to}
                                min={filters.from}
                                onChange={(event) =>
                                    event.target.value &&
                                    apply({ to: event.target.value })
                                }
                                className="w-40"
                                aria-label="Hasta"
                            />
                            {select(
                                'unit',
                                UnitLabel,
                                `Cualquier ${unitLabel}`,
                                units,
                            )}
                            {select('type', 'Tipo', 'Todos los tipos', types)}
                            {points.length > 1 &&
                                select(
                                    'point',
                                    'Punto de acceso',
                                    'Todos los puntos',
                                    points,
                                )}
                            {select('status', 'Estado', 'Adentro y salieron', [
                                { value: 'inside', label: 'Solo adentro' },
                                { value: 'exited', label: 'Solo salieron' },
                            ])}
                            {select(
                                'origin',
                                'Invitación',
                                'Con y sin invitación',
                                [
                                    {
                                        value: 'invited',
                                        label: 'Solo con invitación',
                                    },
                                    {
                                        value: 'direct',
                                        label: 'Solo sin invitación',
                                    },
                                ],
                            )}
                            <Input
                                value={plate}
                                onChange={(event) =>
                                    setPlate(event.target.value)
                                }
                                onBlur={applyPlate}
                                onKeyDown={(event) => {
                                    if (event.key === 'Enter') {
                                        event.preventDefault();
                                        applyPlate();
                                    }
                                }}
                                placeholder="Placa"
                                maxLength={12}
                                className="w-28 uppercase"
                                aria-label="Placa"
                            />
                        </div>
                    }
                />
            </div>
        </>
    );
}

VisitLogPage.layout = {
    breadcrumbs: [{ title: 'Bitácora', href: log() }],
};

/** FV1 (ACC-16): a cuántos días se borran las fotos de las visitas. */
function PhotoSettings({
    settings,
}: {
    settings: { days: number; max_days: number; can_update: boolean };
}) {
    const form = useForm({ visit_photo_days: String(settings.days) });

    if (!settings.can_update) {
        return (
            <p className="text-sm text-muted-foreground">
                Las fotos de las visitas se borran solas a los {settings.days}{' '}
                días.
            </p>
        );
    }

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(photoSettingsRoute().url, { preserveScroll: true });
    };

    return (
        <form
            onSubmit={submit}
            className="flex flex-wrap items-center gap-2 text-sm"
            data-form="photo-settings"
        >
            <label htmlFor="visit_photo_days" className="text-muted-foreground">
                Las fotos de las visitas se borran solas a los
            </label>
            <Input
                id="visit_photo_days"
                type="number"
                min={1}
                max={settings.max_days}
                className="w-20"
                value={form.data.visit_photo_days}
                onChange={(event) =>
                    form.setData('visit_photo_days', event.target.value)
                }
            />
            <span className="text-muted-foreground">días.</span>
            <Button
                type="submit"
                size="sm"
                variant="outline"
                disabled={
                    form.processing ||
                    form.data.visit_photo_days === String(settings.days)
                }
            >
                Guardar
            </Button>
            {form.errors.visit_photo_days && (
                <span className="text-destructive">
                    {form.errors.visit_photo_days}
                </span>
            )}
        </form>
    );
}
