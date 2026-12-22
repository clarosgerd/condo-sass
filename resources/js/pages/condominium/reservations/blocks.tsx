import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { ReservationList } from '@/components/reservations/reservation-list';
import { Field } from '@/components/tenancy/field';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate } from '@/lib/format';
import { index as amenitiesIndex } from '@/routes/condominium/reservations/amenities';
import {
    destroy,
    index,
    store,
} from '@/routes/condominium/reservations/blocks';
import type { AmenityBlock, Reservation } from '@/types';

export default function AmenityBlocks({
    amenity,
    blocks,
    affected,
    today,
}: {
    amenity: { id: number; name: string; schedule: string };
    blocks: AmenityBlock[];
    affected: Reservation[];
    today: string;
}) {
    const form = useForm({
        from: today,
        to: today,
        all_day: true,
        start: '',
        end: '',
        reason: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, all_day: data.all_day ? 1 : 0 }));
        form.post(store(amenity.id).url, {
            preserveScroll: true,
            onSuccess: () => form.reset('reason', 'start', 'end'),
        });
    };

    const remove = (block: AmenityBlock) => {
        if (confirm(`¿Quitar el bloqueo "${block.reason}"?`)) {
            router.delete(
                destroy({ amenity: amenity.id, block: block.id }).url,
                {
                    preserveScroll: true,
                },
            );
        }
    };

    const range = (block: AmenityBlock) => {
        const days =
            block.from === block.to
                ? formatDate(block.from)
                : `${formatDate(block.from)} al ${formatDate(block.to)}`;

        return block.start === null
            ? `${days}, todo el día`
            : `${days}, ${block.start} a ${block.end}`;
    };

    return (
        <>
            <Head title={`Bloqueos de ${amenity.name}`} />

            <div className="max-w-4xl space-y-8 p-4">
                <Heading
                    title={`Bloqueos de ${amenity.name}`}
                    description="Mientras dura un bloqueo nadie puede reservar el área. Las reservas que ya estaban no se anulan solas: aparecen abajo para que las canceles o las dejes."
                />

                <form
                    onSubmit={submit}
                    className="space-y-4 rounded-lg border p-4"
                    data-form="block"
                >
                    <h2 className="font-medium">Nuevo bloqueo</h2>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            id="from"
                            label="Desde el día"
                            error={form.errors.from}
                        >
                            <Input
                                id="from"
                                type="date"
                                min={today}
                                value={form.data.from}
                                onChange={(event) => {
                                    form.setData((data) => ({
                                        ...data,
                                        from: event.target.value,
                                        to:
                                            data.to < event.target.value
                                                ? event.target.value
                                                : data.to,
                                    }));
                                }}
                                required
                            />
                        </Field>
                        <Field
                            id="to"
                            label="Hasta el día"
                            error={form.errors.to}
                        >
                            <Input
                                id="to"
                                type="date"
                                min={form.data.from}
                                value={form.data.to}
                                onChange={(event) =>
                                    form.setData('to', event.target.value)
                                }
                                required
                            />
                        </Field>
                    </div>
                    <div className="flex items-center gap-2">
                        <Checkbox
                            id="all_day"
                            checked={form.data.all_day}
                            onCheckedChange={(checked) =>
                                form.setData('all_day', checked === true)
                            }
                        />
                        <Label htmlFor="all_day" className="font-normal">
                            Días enteros
                        </Label>
                    </div>
                    {!form.data.all_day && (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field
                                id="start"
                                label="Desde la hora (del primer día)"
                                error={form.errors.start}
                            >
                                <Input
                                    id="start"
                                    type="time"
                                    value={form.data.start}
                                    onChange={(event) =>
                                        form.setData(
                                            'start',
                                            event.target.value,
                                        )
                                    }
                                    required
                                />
                            </Field>
                            <Field
                                id="end"
                                label="Hasta la hora (del último día)"
                                error={
                                    form.errors.end ??
                                    (
                                        form.errors as Record<
                                            string,
                                            string | undefined
                                        >
                                    ).ends_at
                                }
                            >
                                <Input
                                    id="end"
                                    type="time"
                                    value={form.data.end}
                                    onChange={(event) =>
                                        form.setData('end', event.target.value)
                                    }
                                    required
                                />
                            </Field>
                        </div>
                    )}
                    <Field
                        id="reason"
                        label="Motivo"
                        hint="Lo ven los residentes al buscar horario."
                        error={form.errors.reason}
                    >
                        <Input
                            id="reason"
                            value={form.data.reason}
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                            maxLength={150}
                            required
                            placeholder="Mantenimiento de la piscina"
                        />
                    </Field>
                    <Button type="submit" disabled={form.processing}>
                        Bloquear
                    </Button>
                </form>

                <section className="space-y-3">
                    <h2 className="font-medium">Bloqueos vigentes</h2>
                    {blocks.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No hay bloqueos. Se puede reservar en el horario:{' '}
                            {amenity.schedule}.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border text-sm">
                            {blocks.map((block) => (
                                <li
                                    key={block.id}
                                    data-block={block.reason}
                                    className="flex items-center justify-between gap-3 px-4 py-2"
                                >
                                    <span>
                                        <span className="font-medium">
                                            {block.reason}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {' '}
                                            · {range(block)}
                                        </span>
                                    </span>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => remove(block)}
                                        aria-label={`Quitar el bloqueo ${block.reason}`}
                                    >
                                        Quitar
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                {affected.length > 0 && (
                    <section className="space-y-3" data-affected>
                        <h2 className="font-medium">
                            Reservas dentro de un bloqueo
                        </h2>
                        <ReservationList
                            reservations={affected}
                            canCancel
                            empty=""
                        />
                    </section>
                )}
            </div>
        </>
    );
}

AmenityBlocks.layout = (props: { amenity: { id: number; name: string } }) => ({
    breadcrumbs: [
        { title: 'Áreas comunes', href: amenitiesIndex() },
        {
            title: `Bloqueos de ${props.amenity.name}`,
            href: index(props.amenity.id),
        },
    ],
});
