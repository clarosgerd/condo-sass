import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, Printer } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Field } from '@/components/tenancy/field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { index } from '@/routes/condominium/access/rounds';
import {
    print,
    store as storeCheckpoint,
    update as updateCheckpoint,
} from '@/routes/condominium/access/rounds/checkpoints';
import {
    store as storeSchedule,
    update as updateSchedule,
} from '@/routes/condominium/access/rounds/schedules';
import { setup } from '@/routes/condominium/access/rounds';

type Checkpoint = {
    id: number;
    name: string;
    hint: string | null;
    is_active: boolean;
};

type Schedule = {
    id: number;
    name: string;
    starts_at: string;
    ends_at: string;
    every_minutes: number;
    days: number[];
    checkpoint_ids: number[];
    is_active: boolean;
};

const DAYS = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

/**
 * RD1 (ACC-17): los puntos de control (con su QR para imprimir) y las rondas con horario.
 */
export default function RoundsSetup({
    checkpoints,
    schedules,
}: {
    checkpoints: Checkpoint[];
    schedules: Schedule[];
}) {
    const names = new Map(checkpoints.map((point) => [point.id, point.name]));
    const active = checkpoints.filter((point) => point.is_active);

    return (
        <>
            <Head title="Puntos y horarios de ronda" />

            <div className="max-w-4xl space-y-8 p-4">
                <Heading
                    title="Puntos y horarios de ronda"
                    description="Cargá los puntos por donde pasa el guardia, imprimí sus QR y pegalos en cada lugar. Después armá las rondas con su horario."
                />

                <section className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="font-medium">Puntos</h2>
                        <div className="flex gap-2">
                            {active.length > 0 && (
                                <Button variant="outline" asChild>
                                    <a
                                        href={print().url}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <Printer />
                                        Imprimir QR
                                    </a>
                                </Button>
                            )}
                            <CheckpointDialog
                                trigger={
                                    <Button>
                                        <Plus />
                                        Nuevo punto
                                    </Button>
                                }
                            />
                        </div>
                    </div>
                    {checkpoints.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Todavía no hay puntos.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border">
                            {checkpoints.map((point) => (
                                <li
                                    key={point.id}
                                    className="flex items-center justify-between gap-3 p-3 text-sm"
                                >
                                    <div>
                                        <span className="font-medium">
                                            {point.name}
                                        </span>
                                        {!point.is_active && (
                                            <Badge
                                                variant="outline"
                                                className="ml-2"
                                            >
                                                Inactivo
                                            </Badge>
                                        )}
                                        {point.hint && (
                                            <div className="text-muted-foreground">
                                                {point.hint}
                                            </div>
                                        )}
                                    </div>
                                    <CheckpointDialog
                                        checkpoint={point}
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
                </section>

                <section className="space-y-3">
                    <div className="flex items-center justify-between gap-2">
                        <h2 className="font-medium">Rondas</h2>
                        {active.length > 0 && (
                            <ScheduleDialog
                                checkpoints={active}
                                trigger={
                                    <Button>
                                        <Plus />
                                        Nueva ronda
                                    </Button>
                                }
                            />
                        )}
                    </div>
                    {schedules.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {active.length === 0
                                ? 'Primero cargá los puntos.'
                                : 'Todavía no hay rondas.'}
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border">
                            {schedules.map((schedule) => (
                                <li
                                    key={schedule.id}
                                    className="flex items-center justify-between gap-3 p-3 text-sm"
                                >
                                    <div>
                                        <span className="font-medium">
                                            {schedule.name}
                                        </span>
                                        {!schedule.is_active && (
                                            <Badge
                                                variant="outline"
                                                className="ml-2"
                                            >
                                                Pausada
                                            </Badge>
                                        )}
                                        <div className="text-muted-foreground">
                                            {schedule.starts_at}–
                                            {schedule.ends_at}, cada{' '}
                                            {schedule.every_minutes} min ·{' '}
                                            {schedule.days.length === 7
                                                ? 'todos los días'
                                                : schedule.days
                                                      .map(
                                                          (day) =>
                                                              DAYS[day - 1],
                                                      )
                                                      .join(', ')}
                                        </div>
                                        <div className="text-muted-foreground">
                                            {schedule.checkpoint_ids
                                                .map((id) => names.get(id))
                                                .filter(Boolean)
                                                .join(' → ')}
                                        </div>
                                    </div>
                                    <ScheduleDialog
                                        schedule={schedule}
                                        checkpoints={active}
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
                </section>

                <Button variant="outline" asChild>
                    <Link href={index()}>Ver las rondas</Link>
                </Button>
            </div>
        </>
    );
}

function CheckpointDialog({
    checkpoint,
    trigger,
}: {
    checkpoint?: Checkpoint;
    trigger: ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        name: checkpoint?.name ?? '',
        hint: checkpoint?.hint ?? '',
        is_active: checkpoint?.is_active ?? true,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);

                if (!checkpoint) {
                    form.reset();
                }
            },
        };

        if (checkpoint) {
            form.put(updateCheckpoint(checkpoint.id).url, options);
        } else {
            form.post(storeCheckpoint().url, options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>
                            {checkpoint ? 'Editar punto' : 'Nuevo punto'}
                        </DialogTitle>
                        <DialogDescription>
                            Un lugar por donde pasa el guardia. Su QR se imprime
                            desde esta pantalla.
                        </DialogDescription>
                    </DialogHeader>
                    <Field id="cp-name" label="Nombre" error={form.errors.name}>
                        <Input
                            id="cp-name"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                            placeholder="Portón de atrás"
                        />
                    </Field>
                    <Field
                        id="cp-hint"
                        label="Dónde está el cartel"
                        error={form.errors.hint}
                    >
                        <Input
                            id="cp-hint"
                            value={form.data.hint}
                            onChange={(event) =>
                                form.setData('hint', event.target.value)
                            }
                            placeholder="En la columna, a la izquierda"
                        />
                    </Field>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={form.data.is_active}
                            onChange={(event) =>
                                form.setData('is_active', event.target.checked)
                            }
                        />
                        Activo (un punto inactivo sale de las rondas)
                    </label>
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            Guardar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function ScheduleDialog({
    schedule,
    checkpoints,
    trigger,
}: {
    schedule?: Schedule;
    checkpoints: Checkpoint[];
    trigger: ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        name: schedule?.name ?? '',
        starts_at: schedule?.starts_at ?? '22:00',
        ends_at: schedule?.ends_at ?? '06:00',
        every_minutes: String(schedule?.every_minutes ?? 120),
        days: schedule?.days ?? [1, 2, 3, 4, 5, 6, 7],
        checkpoint_ids:
            schedule?.checkpoint_ids ?? checkpoints.map((point) => point.id),
        is_active: schedule?.is_active ?? true,
    });

    const toggle = (key: 'days' | 'checkpoint_ids', value: number) =>
        form.setData(
            key,
            form.data[key].includes(value)
                ? form.data[key].filter((item) => item !== value)
                : [...form.data[key], value],
        );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        };

        if (schedule) {
            form.put(updateSchedule(schedule.id).url, options);
        } else {
            form.post(storeSchedule().url, options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent className="max-h-[90vh] overflow-y-auto">
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>
                            {schedule ? 'Editar ronda' : 'Nueva ronda'}
                        </DialogTitle>
                        <DialogDescription>
                            Una vuelta por todos sus puntos cada tantos minutos.
                            Si termina antes de empezar (22:00 a 06:00), sigue
                            al día siguiente.
                        </DialogDescription>
                    </DialogHeader>
                    <Field id="rs-name" label="Nombre" error={form.errors.name}>
                        <Input
                            id="rs-name"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                            placeholder="Ronda nocturna"
                        />
                    </Field>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field
                            id="rs-start"
                            label="Desde"
                            error={form.errors.starts_at}
                        >
                            <Input
                                id="rs-start"
                                type="time"
                                value={form.data.starts_at}
                                onChange={(event) =>
                                    form.setData(
                                        'starts_at',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            id="rs-end"
                            label="Hasta"
                            error={form.errors.ends_at}
                        >
                            <Input
                                id="rs-end"
                                type="time"
                                value={form.data.ends_at}
                                onChange={(event) =>
                                    form.setData('ends_at', event.target.value)
                                }
                            />
                        </Field>
                        <Field
                            id="rs-every"
                            label="Cada (minutos)"
                            error={form.errors.every_minutes}
                        >
                            <Input
                                id="rs-every"
                                type="number"
                                min={15}
                                max={1440}
                                value={form.data.every_minutes}
                                onChange={(event) =>
                                    form.setData(
                                        'every_minutes',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                    </div>
                    <fieldset className="space-y-2">
                        <legend className="text-sm font-medium">Días</legend>
                        <div className="flex flex-wrap gap-3">
                            {DAYS.map((label, position) => (
                                <label
                                    key={label}
                                    className="flex items-center gap-1 text-sm"
                                >
                                    <input
                                        type="checkbox"
                                        checked={form.data.days.includes(
                                            position + 1,
                                        )}
                                        onChange={() =>
                                            toggle('days', position + 1)
                                        }
                                    />
                                    {label}
                                </label>
                            ))}
                        </div>
                        <InputError message={form.errors.days} />
                    </fieldset>
                    <fieldset className="space-y-2">
                        <legend className="text-sm font-medium">Puntos</legend>
                        <div className="grid gap-1">
                            {checkpoints.map((point) => (
                                <label
                                    key={point.id}
                                    className="flex items-center gap-2 text-sm"
                                >
                                    <input
                                        type="checkbox"
                                        checked={form.data.checkpoint_ids.includes(
                                            point.id,
                                        )}
                                        onChange={() =>
                                            toggle('checkpoint_ids', point.id)
                                        }
                                    />
                                    {point.name}
                                </label>
                            ))}
                        </div>
                        <InputError message={form.errors.checkpoint_ids} />
                    </fieldset>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={form.data.is_active}
                            onChange={(event) =>
                                form.setData('is_active', event.target.checked)
                            }
                        />
                        Activa (pausada no se controla ni avisa)
                    </label>
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            Guardar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

RoundsSetup.layout = {
    breadcrumbs: [
        { title: 'Rondas', href: index() },
        { title: 'Puntos y horarios', href: setup() },
    ],
};
