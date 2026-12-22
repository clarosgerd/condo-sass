import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { WEEK_DAYS } from '@/lib/reservations';
import {
    index,
    store,
    update,
} from '@/routes/condominium/reservations/amenities';
import type { Amenity } from '@/types';

type AmenityFormData = {
    name: string;
    description: string;
    is_active: boolean;
    requires_approval: boolean;
    days: number[];
    all_day: boolean;
    opens_at: string;
    closes_at: string;
    min_minutes: string;
    max_minutes: string;
    min_notice_hours: string;
    max_advance_days: string;
    monthly_limit: string;
    photo: File | null;
    remove_photo: boolean;
    price: string;
    booking_amount: string;
    deposit: string;
    balance_due_days: string;
    refund_notice_days: string;
};

/** RP1: 15000 centavos → "150.00" para el campo; 0 queda vacío. */
function moneyInput(minor: number | undefined): string {
    return minor === undefined || minor === 0 ? '' : (minor / 100).toFixed(2);
}

export default function AmenityForm({
    amenity,
    mimes,
    max_kb,
}: {
    amenity: Amenity | null;
    mimes: string;
    max_kb: number;
}) {
    const form = useForm<AmenityFormData>({
        name: amenity?.name ?? '',
        description: amenity?.description ?? '',
        is_active: amenity?.is_active ?? true,
        requires_approval: amenity?.requires_approval ?? true,
        days: amenity?.days ?? [1, 2, 3, 4, 5, 6, 7],
        all_day: amenity !== null && amenity.opens_at === null,
        opens_at: amenity?.opens_at ?? '08:00',
        closes_at: amenity?.closes_at ?? '22:00',
        min_minutes: String(amenity?.min_minutes ?? 60),
        max_minutes: String(amenity?.max_minutes ?? 240),
        min_notice_hours: String(amenity?.min_notice_hours ?? 24),
        max_advance_days: String(amenity?.max_advance_days ?? 60),
        monthly_limit: amenity?.monthly_limit?.toString() ?? '',
        photo: null,
        remove_photo: false,
        price: moneyInput(amenity?.price),
        booking_amount: moneyInput(amenity?.booking_amount),
        deposit: moneyInput(amenity?.deposit),
        balance_due_days: String(amenity?.balance_due_days ?? 0),
        refund_notice_days: String(amenity?.refund_notice_days ?? 0),
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        // Con foto va multipart; los booleanos viajan como 1/0 para que PHP los lea.
        form.transform((data) => ({
            ...data,
            is_active: data.is_active ? 1 : 0,
            requires_approval: data.requires_approval ? 1 : 0,
            all_day: data.all_day ? 1 : 0,
            remove_photo: data.remove_photo ? 1 : 0,
        }));
        form.post(amenity === null ? store().url : update(amenity.id).url, {
            forceFormData: true,
        });
    };

    const toggleDay = (day: number, checked: boolean) =>
        form.setData(
            'days',
            checked
                ? [...form.data.days, day]
                : form.data.days.filter((value) => value !== day),
        );

    const number = (
        key:
            | 'min_minutes'
            | 'max_minutes'
            | 'min_notice_hours'
            | 'max_advance_days'
            | 'monthly_limit'
            | 'balance_due_days'
            | 'refund_notice_days',
        label: string,
        hint: string,
        min: number,
        max: number,
    ) => (
        <Field id={key} label={label} hint={hint} error={form.errors[key]}>
            <Input
                id={key}
                type="number"
                inputMode="numeric"
                min={min}
                max={max}
                value={form.data[key]}
                onChange={(event) => form.setData(key, event.target.value)}
                required={key !== 'monthly_limit'}
            />
        </Field>
    );

    const money = (
        key: 'price' | 'booking_amount' | 'deposit',
        label: string,
        hint: string,
    ) => (
        <Field id={key} label={label} hint={hint} error={form.errors[key]}>
            <Input
                id={key}
                inputMode="decimal"
                value={form.data[key]}
                onChange={(event) => form.setData(key, event.target.value)}
                placeholder="0"
                maxLength={12}
            />
        </Field>
    );

    const check = (
        key: 'is_active' | 'requires_approval' | 'all_day',
        label: string,
    ) => (
        <div className="flex items-center gap-2">
            <Checkbox
                id={key}
                checked={form.data[key]}
                onCheckedChange={(checked) =>
                    form.setData(key, checked === true)
                }
            />
            <Label htmlFor={key} className="font-normal">
                {label}
            </Label>
        </div>
    );

    const title = amenity === null ? 'Nueva área' : `Editar ${amenity.name}`;
    const accept = mimes
        .split(',')
        .map((extension) => `.${extension}`)
        .join(',');

    return (
        <>
            <Head title={title} />

            <form onSubmit={submit} className="max-w-3xl space-y-8 p-4">
                <Heading
                    title={title}
                    description="Las reglas valen para los pedidos de los residentes. La administración puede reservar fuera de la anticipación y del límite."
                />

                <section className="space-y-4">
                    <Field id="name" label="Nombre" error={form.errors.name}>
                        <Input
                            id="name"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                            maxLength={60}
                            required
                            autoFocus
                            placeholder="Salón de eventos"
                        />
                    </Field>
                    <Field
                        id="description"
                        label="Descripción"
                        hint="Capacidad, qué incluye, qué hay que dejar limpio. La ven los residentes."
                        error={form.errors.description}
                    >
                        <textarea
                            id="description"
                            value={form.data.description}
                            onChange={(event) =>
                                form.setData('description', event.target.value)
                            }
                            rows={4}
                            maxLength={2000}
                            className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                        />
                    </Field>
                    <Field
                        id="photo"
                        label={amenity?.photo_url ? 'Reemplazar foto' : 'Foto'}
                        hint={`JPG, PNG o WebP, hasta ${Math.round(max_kb / 1024)} MB.`}
                        error={form.errors.photo}
                    >
                        <Input
                            id="photo"
                            type="file"
                            accept={accept}
                            onChange={(event) =>
                                form.setData(
                                    'photo',
                                    event.target.files?.[0] ?? null,
                                )
                            }
                        />
                    </Field>
                    {amenity?.photo_url && (
                        <div className="flex items-center gap-4">
                            <img
                                src={amenity.photo_url}
                                alt=""
                                className="h-20 w-32 rounded-md object-cover"
                            />
                            <div className="flex items-center gap-2">
                                <Checkbox
                                    id="remove_photo"
                                    checked={form.data.remove_photo}
                                    onCheckedChange={(checked) =>
                                        form.setData(
                                            'remove_photo',
                                            checked === true,
                                        )
                                    }
                                />
                                <Label
                                    htmlFor="remove_photo"
                                    className="font-normal"
                                >
                                    Quitar la foto
                                </Label>
                            </div>
                        </div>
                    )}
                </section>

                <fieldset className="space-y-4">
                    <legend className="font-medium">
                        Cuándo se puede usar
                    </legend>
                    <div className="flex flex-wrap gap-x-5 gap-y-3">
                        {WEEK_DAYS.map((day) => (
                            <div
                                key={day.value}
                                className="flex items-center gap-2"
                            >
                                <Checkbox
                                    id={`day_${day.value}`}
                                    checked={form.data.days.includes(day.value)}
                                    onCheckedChange={(checked) =>
                                        toggleDay(day.value, checked === true)
                                    }
                                />
                                <Label
                                    htmlFor={`day_${day.value}`}
                                    className="font-normal"
                                >
                                    {day.label}
                                </Label>
                            </div>
                        ))}
                    </div>
                    {form.errors.days && (
                        <p className="text-sm text-destructive">
                            {form.errors.days}
                        </p>
                    )}
                    {check('all_day', 'Todo el día')}
                    {!form.data.all_day && (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field
                                id="opens_at"
                                label="Desde"
                                error={form.errors.opens_at}
                            >
                                <Input
                                    id="opens_at"
                                    type="time"
                                    value={form.data.opens_at}
                                    onChange={(event) =>
                                        form.setData(
                                            'opens_at',
                                            event.target.value,
                                        )
                                    }
                                    required
                                />
                            </Field>
                            <Field
                                id="closes_at"
                                label="Hasta"
                                error={form.errors.closes_at}
                            >
                                <Input
                                    id="closes_at"
                                    type="time"
                                    value={form.data.closes_at}
                                    onChange={(event) =>
                                        form.setData(
                                            'closes_at',
                                            event.target.value,
                                        )
                                    }
                                    required
                                />
                            </Field>
                        </div>
                    )}
                </fieldset>

                <fieldset className="space-y-4">
                    <legend className="font-medium">
                        Reglas de cada reserva
                    </legend>
                    <div className="grid gap-4 sm:grid-cols-2">
                        {number(
                            'min_minutes',
                            'Duración mínima (minutos)',
                            'Desde 15.',
                            15,
                            1440,
                        )}
                        {number(
                            'max_minutes',
                            'Duración máxima (minutos)',
                            'Hasta 1440, un día entero.',
                            15,
                            1440,
                        )}
                        {number(
                            'min_notice_hours',
                            'Anticipación mínima (horas)',
                            'Con 0 se puede pedir para dentro de un rato.',
                            0,
                            720,
                        )}
                        {number(
                            'max_advance_days',
                            'Anticipación máxima (días)',
                            'Hasta cuántos días antes se puede pedir.',
                            1,
                            365,
                        )}
                        {number(
                            'monthly_limit',
                            'Reservas por vivienda por mes',
                            'Vacío es sin límite.',
                            1,
                            100,
                        )}
                    </div>
                </fieldset>

                <fieldset className="space-y-4" data-amenity-prices>
                    <legend className="font-medium">Costo</legend>
                    <p className="text-sm text-muted-foreground">
                        En bolivianos. Vacío es gratis. Si se cobra, la reserva
                        queda esperando pago hasta que confirmes que llegó lo
                        que se paga al reservar.
                    </p>
                    <div className="grid gap-4 sm:grid-cols-3">
                        {money(
                            'price',
                            'Precio de uso',
                            'Lo que cuesta usarla.',
                        )}
                        {money(
                            'booking_amount',
                            'Al reservar',
                            'La parte del precio que confirma la reserva. Puede ser todo.',
                        )}
                        {money(
                            'deposit',
                            'Garantía',
                            'Se devuelve si el área queda bien.',
                        )}
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        {number(
                            'balance_due_days',
                            'Saldo y garantía (días antes)',
                            'Cuántos días antes del uso se pagan. 0 es el mismo día.',
                            0,
                            365,
                        )}
                        {number(
                            'refund_notice_days',
                            'Devolver la reserva (días antes)',
                            'Si el residente cancela con esta anticipación, se le devuelve lo que pagó al reservar.',
                            0,
                            365,
                        )}
                    </div>
                </fieldset>

                <fieldset className="space-y-4">
                    <legend className="font-medium">Aprobación y estado</legend>
                    {check(
                        'requires_approval',
                        'La administración aprueba cada pedido',
                    )}
                    {check('is_active', 'Activa: se ofrece para reservar')}
                </fieldset>

                <div className="flex gap-2">
                    <Button type="submit" disabled={form.processing}>
                        {amenity === null ? 'Crear' : 'Guardar'}
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={index()}>Cancelar</Link>
                    </Button>
                </div>
            </form>
        </>
    );
}

AmenityForm.layout = {
    breadcrumbs: [{ title: 'Áreas comunes', href: index() }],
};
