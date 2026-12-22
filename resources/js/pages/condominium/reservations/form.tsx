import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { durationLabel } from '@/lib/reservations';
import { index, store } from '@/routes/condominium/reservations';
import type { AmenityOption } from '@/types';

type UnitOption = { id: number; code: string; resident: string | null };

export default function ReservationForm({
    amenities,
    units,
    today,
    date,
    amenity_id,
}: {
    amenities: AmenityOption[];
    units: UnitOption[];
    today: string;
    date: string | null;
    amenity_id: number | null;
}) {
    const form = useForm({
        amenity_id: String(amenity_id ?? amenities[0]?.id ?? ''),
        unit_id: '',
        date: date ?? today,
        start: '',
        end: '',
        note: '',
        no_charge: false,
    });
    // CreateReservation responde las reglas del área en starts_at / ends_at.
    const errors = form.errors as Record<string, string | undefined>;
    const amenity = amenities.find(
        (option) => String(option.id) === form.data.amenity_id,
    );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        // Sin cobro solo cuenta en un área que se cobra.
        form.transform((data) => ({
            ...data,
            no_charge: amenity?.charges && data.no_charge ? 1 : 0,
        }));
        form.post(store().url);
    };

    if (amenities.length === 0) {
        return (
            <div className="max-w-3xl space-y-4 p-4">
                <Head title="Nueva reserva" />
                <Heading title="Nueva reserva" />
                <p className="rounded-lg border border-dashed p-6 text-sm text-muted-foreground">
                    No hay áreas activas. Cargá una en Áreas comunes.
                </p>
            </div>
        );
    }

    return (
        <>
            <Head title="Nueva reserva" />

            <form onSubmit={submit} className="max-w-3xl space-y-6 p-4">
                <Heading
                    title="Nueva reserva"
                    description="Queda aprobada. Respeta el horario, la duración y los bloqueos del área, pero no la anticipación ni el límite por vivienda."
                />

                <div className="grid gap-4 sm:grid-cols-2">
                    <Field
                        id="amenity_id"
                        label="Área"
                        error={errors.amenity_id}
                    >
                        <NativeSelect
                            id="amenity_id"
                            value={form.data.amenity_id}
                            onChange={(event) =>
                                form.setData('amenity_id', event.target.value)
                            }
                        >
                            {amenities.map((option) => (
                                <option key={option.id} value={option.id}>
                                    {option.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field
                        id="unit_id"
                        label="Vivienda"
                        error={form.errors.unit_id}
                    >
                        <NativeSelect
                            id="unit_id"
                            value={form.data.unit_id}
                            onChange={(event) =>
                                form.setData('unit_id', event.target.value)
                            }
                            required
                        >
                            <option value="">Elegí una vivienda</option>
                            {units.map((unit) => (
                                <option key={unit.id} value={unit.id}>
                                    {unit.code}
                                    {unit.resident ? ` · ${unit.resident}` : ''}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                </div>

                {amenity && (
                    <p
                        data-amenity-rules
                        className="rounded-md bg-muted px-3 py-2 text-sm text-muted-foreground"
                    >
                        {amenity.schedule} · de{' '}
                        {durationLabel(amenity.min_minutes)} a{' '}
                        {durationLabel(amenity.max_minutes)}
                    </p>
                )}

                <div className="grid items-start gap-4 sm:grid-cols-3">
                    <Field id="date" label="Día" error={form.errors.date}>
                        <Input
                            id="date"
                            type="date"
                            min={today}
                            value={form.data.date}
                            onChange={(event) =>
                                form.setData('date', event.target.value)
                            }
                            required
                        />
                    </Field>
                    <Field
                        id="start"
                        label="Desde"
                        error={errors.start ?? errors.starts_at}
                    >
                        <Input
                            id="start"
                            type="time"
                            step={900}
                            value={form.data.start}
                            onChange={(event) =>
                                form.setData('start', event.target.value)
                            }
                            required
                        />
                    </Field>
                    <Field
                        id="end"
                        label="Hasta"
                        hint="00:00 es la medianoche, al final del día."
                        error={errors.end ?? errors.ends_at}
                    >
                        <Input
                            id="end"
                            type="time"
                            step={900}
                            value={form.data.end}
                            onChange={(event) =>
                                form.setData('end', event.target.value)
                            }
                            required
                        />
                    </Field>
                </div>

                <Field
                    id="note"
                    label="Nota (opcional)"
                    error={form.errors.note}
                >
                    <Input
                        id="note"
                        value={form.data.note}
                        onChange={(event) =>
                            form.setData('note', event.target.value)
                        }
                        maxLength={500}
                        placeholder="Cumpleaños, 30 invitados"
                    />
                </Field>

                {amenity?.charges && (
                    <div className="space-y-1" data-no-charge>
                        <div className="flex items-center gap-2">
                            <Checkbox
                                id="no_charge"
                                checked={form.data.no_charge}
                                onCheckedChange={(checked) =>
                                    form.setData('no_charge', checked === true)
                                }
                            />
                            <Label htmlFor="no_charge" className="font-normal">
                                Sin cobro: uso del condominio, como una asamblea
                            </Label>
                        </div>
                        <p className="pl-6 text-sm text-muted-foreground">
                            {form.data.no_charge
                                ? 'Queda aprobada, sin precio ni garantía.'
                                : 'Si no, queda esperando el pago del área.'}
                        </p>
                    </div>
                )}

                <div className="flex gap-2">
                    <Button type="submit" disabled={form.processing}>
                        Reservar
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={index()}>Volver</Link>
                    </Button>
                </div>
            </form>
        </>
    );
}

ReservationForm.layout = {
    breadcrumbs: [{ title: 'Reservas', href: index() }],
};
