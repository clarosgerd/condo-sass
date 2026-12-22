import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatLongDay } from '@/lib/format';
import { costOf, rulesOf } from '@/lib/reservations';
import { create, index, store } from '@/routes/condominium/my-reservations';
import type { Amenity, BusySlot } from '@/types';

type UnitOption = { id: number; code: string };

/**
 * RS4 (RES-04): el residente pide un horario para una de sus viviendas. Ve lo ocupado del día elegido,
 * sin de quién es; las reglas del área las revisa el servidor al guardar.
 */
export default function MyReservationForm({
    amenities,
    units,
    today,
    date,
    amenity_id,
    busy,
    overdue_units,
}: {
    amenities: Amenity[];
    units: UnitOption[];
    today: string;
    date: string;
    amenity_id: number | null;
    busy: BusySlot[];
    overdue_units: number[];
}) {
    const form = useForm({
        amenity_id: String(amenity_id ?? amenities[0]?.id ?? ''),
        unit_id: units.length === 1 ? String(units[0].id) : '',
        date,
        start: '',
        end: '',
        note: '',
    });
    // CreateReservation responde las reglas del área en starts_at / ends_at.
    const errors = form.errors as Record<string, string | undefined>;
    const amenity = amenities.find(
        (option) => String(option.id) === form.data.amenity_id,
    );
    const slots = [...busy].sort((a, b) => a.start.localeCompare(b.start));

    // Lo ocupado viene del servidor: se pide de nuevo al cambiar el área o el día.
    const look = (area: string, fecha: string) =>
        router.get(
            create().url,
            { area, fecha },
            {
                only: ['busy'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );

    // RP2: con deuda vencida no se reservan áreas que se cobran (el servidor también lo rechaza).
    const blocked =
        amenity !== undefined &&
        (amenity.price > 0 || amenity.deposit > 0) &&
        overdue_units.includes(Number(form.data.unit_id));

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(store().url);
    };

    if (amenities.length === 0) {
        return (
            <div className="max-w-3xl space-y-4 p-4">
                <Head title="Pedir una reserva" />
                <Heading title="Pedir una reserva" />
                <p className="rounded-lg border border-dashed p-6 text-sm text-muted-foreground">
                    Todavía no hay áreas para reservar.
                </p>
            </div>
        );
    }

    return (
        <>
            <Head title="Pedir una reserva" />

            <form onSubmit={submit} className="max-w-3xl space-y-6 p-4">
                <Heading
                    title="Pedir una reserva"
                    description="Elegí el área, el día y el horario. Si el área requiere aprobación, te avisamos cuando la administración responda."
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
                            onChange={(event) => {
                                form.setData('amenity_id', event.target.value);
                                look(event.target.value, form.data.date);
                            }}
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
                            {units.length > 1 && (
                                <option value="">Elegí tu vivienda</option>
                            )}
                            {units.map((unit) => (
                                <option key={unit.id} value={unit.id}>
                                    {unit.code}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                </div>

                {amenity && (
                    <div
                        data-amenity-rules
                        className="space-y-1 rounded-md bg-muted px-3 py-2 text-sm text-muted-foreground"
                    >
                        <p className="text-foreground">{amenity.schedule}</p>
                        <p>{rulesOf(amenity).join(' · ')}</p>
                        {costOf(amenity).length > 0 && (
                            <p data-amenity-cost className="text-foreground">
                                {costOf(amenity).join(' · ')}
                            </p>
                        )}
                    </div>
                )}

                {blocked && (
                    <p
                        data-overdue
                        className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
                    >
                        Esta vivienda tiene deuda vencida. Para reservar un área
                        que se cobra, primero ponete al día en Mis pagos.
                    </p>
                )}

                <div className="grid items-start gap-4 sm:grid-cols-3">
                    <Field id="date" label="Día" error={form.errors.date}>
                        <Input
                            id="date"
                            type="date"
                            min={today}
                            value={form.data.date}
                            onChange={(event) => {
                                form.setData('date', event.target.value);

                                if (event.target.value !== '') {
                                    look(
                                        form.data.amenity_id,
                                        event.target.value,
                                    );
                                }
                            }}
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

                <div data-busy className="space-y-2">
                    <h2 className="text-sm font-medium">
                        Ocupado el {formatLongDay(form.data.date || date)}
                    </h2>
                    {slots.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Nada reservado ese día.
                        </p>
                    ) : (
                        <ul className="flex flex-wrap gap-2">
                            {slots.map((slot) => (
                                <li
                                    key={`${slot.start}-${slot.end}-${slot.kind}`}
                                    className="rounded-md border bg-muted px-2 py-1 text-sm"
                                >
                                    {slot.start} a {slot.end}
                                    {slot.kind === 'block' && ' · cerrado'}
                                </li>
                            ))}
                        </ul>
                    )}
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

                <div className="flex gap-2">
                    <Button type="submit" disabled={form.processing || blocked}>
                        {amenity?.requires_approval
                            ? 'Enviar el pedido'
                            : 'Reservar'}
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={index()}>Volver</Link>
                    </Button>
                </div>
            </form>
        </>
    );
}

MyReservationForm.layout = {
    breadcrumbs: [
        { title: 'Mis reservas', href: index() },
        { title: 'Pedir una reserva', href: create() },
    ],
};
