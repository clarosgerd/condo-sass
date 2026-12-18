import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { ChevronDown } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { gate } from '@/routes/condominium/access';
import { store } from '@/routes/condominium/access/visits';

type Option = { value: number | string; label: string };

type TodayVisit = {
    id: number;
    name: string | null;
    document: string | null;
    plate: string | null;
    type: string;
    type_label: string;
    unit: string | null;
    access_point: string;
    entered_at: string;
    exited_at: string | null;
    notes: string | null;
};

/** El último punto de acceso que usó este teléfono, por condominio. */
const pointKey = (condominiumId: number) => `porteria.punto.${condominiumId}`;

export default function Gate({
    units,
    points,
    types,
    today,
    client_uuid,
}: {
    units: Option[];
    points: Option[];
    types: Option[];
    today: TodayVisit[];
    client_uuid: string;
}) {
    const { tenant, UnitLabel, timezone } = useTenant();
    const documentRef = useRef<HTMLInputElement>(null);

    const rememberedPoint = () => {
        const saved = tenant ? localStorage.getItem(pointKey(tenant.id)) : null;

        return points.some((point) => String(point.value) === saved)
            ? (saved as string)
            : String(points[0]?.value ?? '');
    };

    const form = useForm({
        client_uuid,
        document: '',
        name: '',
        type: 'person',
        unit_id: '',
        plate: '',
        access_point_id: rememberedPoint(),
        notes: '',
    });

    const [more, setMore] = useState(false);
    // Se abre solo si hay un error ahí, para que no quede escondido.
    const showMore =
        more ||
        Boolean(
            form.errors.plate ||
            form.errors.access_point_id ||
            form.errors.notes,
        );
    const currentPoint = points.find(
        (point) => String(point.value) === form.data.access_point_id,
    )?.label;

    // Cada ingreso guardado trae un uuid nuevo del servidor.
    useEffect(() => {
        form.setData('client_uuid', client_uuid);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [client_uuid]);

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (tenant) {
            localStorage.setItem(
                pointKey(tenant.id),
                form.data.access_point_id,
            );
        }

        form.post(store().url, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset(
                    'document',
                    'name',
                    'type',
                    'unit_id',
                    'plate',
                    'notes',
                );
                documentRef.current?.focus();
            },
        });
    };

    return (
        <>
            <Head title="Portería" />

            <div className="mx-auto w-full max-w-2xl space-y-6 p-4">
                <Heading
                    title="Registrar ingreso"
                    description="Anotá el CI o el nombre. La hora la pone el sistema."
                />

                <form
                    onSubmit={submit}
                    className="space-y-4 rounded-xl border p-4"
                    data-form="visit"
                >
                    <Field
                        id="document"
                        label="CI"
                        error={form.errors.document}
                    >
                        <Input
                            id="document"
                            ref={documentRef}
                            value={form.data.document}
                            onChange={(event) =>
                                form.setData('document', event.target.value)
                            }
                            inputMode="numeric"
                            autoComplete="off"
                            maxLength={20}
                            autoFocus
                            className="h-12 text-lg"
                        />
                    </Field>

                    <Field
                        id="name"
                        label="Nombre"
                        error={
                            // "Anotá el CI o el nombre" ya sale bajo el CI.
                            form.errors.name === form.errors.document
                                ? undefined
                                : form.errors.name
                        }
                    >
                        <Input
                            id="name"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                            autoComplete="off"
                            autoCapitalize="words"
                            maxLength={120}
                            className="h-12"
                        />
                    </Field>

                    <div className="grid gap-2">
                        <span className="text-sm font-medium">Tipo</span>
                        <div
                            className="grid grid-cols-3 gap-2"
                            role="radiogroup"
                        >
                            {types.map((type) => (
                                <button
                                    key={type.value}
                                    type="button"
                                    role="radio"
                                    aria-checked={form.data.type === type.value}
                                    onClick={() =>
                                        form.setData('type', String(type.value))
                                    }
                                    className={cn(
                                        'h-11 rounded-md border text-sm font-medium transition-colors',
                                        form.data.type === type.value
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'bg-transparent hover:bg-muted',
                                    )}
                                >
                                    {type.label}
                                </button>
                            ))}
                        </div>
                    </div>

                    <Field
                        id="unit_id"
                        label={UnitLabel}
                        error={form.errors.unit_id}
                    >
                        <NativeSelect
                            id="unit_id"
                            value={form.data.unit_id}
                            onChange={(event) =>
                                form.setData('unit_id', event.target.value)
                            }
                            className="h-12"
                        >
                            <option value="">
                                Sin {UnitLabel.toLowerCase()}
                            </option>
                            {units.map((unit) => (
                                <option key={unit.value} value={unit.value}>
                                    {unit.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>

                    {/* Placa, punto y observaciones casi no se usan: van plegados para que el botón quede a mano. */}
                    <button
                        type="button"
                        onClick={() => setMore(!showMore)}
                        aria-expanded={showMore}
                        className="flex w-full items-center justify-between gap-3 rounded-md py-1 text-left text-sm text-muted-foreground"
                    >
                        <span>
                            Más datos: placa
                            {points.length > 1 ? ', punto de acceso' : ''} y
                            observaciones
                        </span>
                        <span className="flex items-center gap-1">
                            {points.length > 1 && currentPoint}
                            <ChevronDown
                                className={cn(
                                    'size-4 transition-transform',
                                    showMore && 'rotate-180',
                                )}
                            />
                        </span>
                    </button>

                    {showMore && (
                        <div className="space-y-4">
                            <Field
                                id="plate"
                                label="Placa"
                                error={form.errors.plate}
                            >
                                <Input
                                    id="plate"
                                    value={form.data.plate}
                                    onChange={(event) =>
                                        form.setData(
                                            'plate',
                                            event.target.value,
                                        )
                                    }
                                    autoComplete="off"
                                    autoCapitalize="characters"
                                    maxLength={12}
                                    className="h-12 uppercase"
                                />
                            </Field>

                            {points.length > 1 && (
                                <Field
                                    id="access_point_id"
                                    label="Punto de acceso"
                                    error={form.errors.access_point_id}
                                >
                                    <NativeSelect
                                        id="access_point_id"
                                        value={form.data.access_point_id}
                                        onChange={(event) =>
                                            form.setData(
                                                'access_point_id',
                                                event.target.value,
                                            )
                                        }
                                        className="h-12"
                                    >
                                        {points.map((point) => (
                                            <option
                                                key={point.value}
                                                value={point.value}
                                            >
                                                {point.label}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>
                            )}

                            <Field
                                id="notes"
                                label="Observaciones"
                                error={form.errors.notes}
                            >
                                <textarea
                                    id="notes"
                                    value={form.data.notes}
                                    onChange={(event) =>
                                        form.setData(
                                            'notes',
                                            event.target.value,
                                        )
                                    }
                                    rows={2}
                                    maxLength={500}
                                    className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                                />
                            </Field>
                        </div>
                    )}

                    <Button
                        type="submit"
                        disabled={form.processing}
                        className="h-12 w-full text-base"
                    >
                        Registrar ingreso
                    </Button>
                </form>

                <section className="space-y-3">
                    <Heading variant="small" title="Ingresos de hoy" />
                    {today.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Todavía no hay ingresos hoy.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-xl border">
                            {today.map((visit) => (
                                <li
                                    key={visit.id}
                                    className="flex items-start justify-between gap-3 p-3"
                                >
                                    <div className="min-w-0">
                                        <div className="truncate font-medium">
                                            {visit.name ?? visit.document}
                                        </div>
                                        <div className="text-sm text-muted-foreground">
                                            {[
                                                visit.name
                                                    ? visit.document
                                                    : null,
                                                visit.unit,
                                                visit.type_label,
                                                visit.plate,
                                                points.length > 1
                                                    ? visit.access_point
                                                    : null,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </div>
                                        {visit.notes && (
                                            <div className="text-sm text-muted-foreground">
                                                {visit.notes}
                                            </div>
                                        )}
                                    </div>
                                    <div className="shrink-0 text-right text-sm tabular-nums">
                                        <div>
                                            Entró{' '}
                                            {formatTime(
                                                visit.entered_at,
                                                timezone,
                                            )}
                                        </div>
                                        {visit.exited_at ? (
                                            <div className="text-muted-foreground">
                                                Salió{' '}
                                                {formatTime(
                                                    visit.exited_at,
                                                    timezone,
                                                )}
                                            </div>
                                        ) : (
                                            <Badge variant="secondary">
                                                Adentro
                                            </Badge>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

Gate.layout = {
    breadcrumbs: [{ title: 'Portería', href: gate() }],
};
