import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Field } from '@/components/tenancy/field';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { WEEK_DAYS } from '@/lib/reservations';
import type { StaffShift } from '@/types';

/** PE2 (PER-03): un turno tipo de una asignación: días, entrada, salida y tolerancia. */
export function ShiftForm({
    url,
    method,
    shift,
    idPrefix,
    onDone,
}: {
    url: string;
    method: 'post' | 'put';
    shift: StaffShift | null;
    idPrefix: string;
    onDone?: () => void;
}) {
    const form = useForm({
        days: shift?.days ?? [1, 2, 3, 4, 5],
        starts_at: shift?.starts_at ?? '08:00',
        ends_at: shift?.ends_at ?? '16:00',
        tolerance_minutes: String(shift?.tolerance_minutes ?? 10),
    });
    const overnight =
        form.data.starts_at !== '' &&
        form.data.ends_at !== '' &&
        form.data.ends_at < form.data.starts_at;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit(method, url, {
            preserveScroll: true,
            onSuccess: () => {
                if (shift === null) {
                    form.reset();
                }

                onDone?.();
            },
        });
    };

    const toggle = (day: number, checked: boolean) =>
        form.setData(
            'days',
            checked
                ? [...form.data.days, day]
                : form.data.days.filter((value) => value !== day),
        );

    return (
        <form onSubmit={submit} className="space-y-3">
            <fieldset className="space-y-2">
                <legend className="text-sm font-medium">Días</legend>
                <div className="flex flex-wrap gap-3">
                    {WEEK_DAYS.map((day) => (
                        <div
                            key={day.value}
                            className="flex items-center gap-1.5"
                        >
                            <Checkbox
                                id={`${idPrefix}_day_${day.value}`}
                                checked={form.data.days.includes(day.value)}
                                onCheckedChange={(checked) =>
                                    toggle(day.value, checked === true)
                                }
                            />
                            <Label htmlFor={`${idPrefix}_day_${day.value}`}>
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
            </fieldset>
            <div className="grid items-start gap-3 sm:grid-cols-3">
                <Field
                    id={`${idPrefix}_starts_at`}
                    label="Entrada"
                    error={form.errors.starts_at}
                >
                    <Input
                        id={`${idPrefix}_starts_at`}
                        type="time"
                        value={form.data.starts_at}
                        onChange={(event) =>
                            form.setData('starts_at', event.target.value)
                        }
                        required
                    />
                </Field>
                <Field
                    id={`${idPrefix}_ends_at`}
                    label="Salida"
                    hint={overnight ? 'Sale al día siguiente.' : undefined}
                    error={form.errors.ends_at}
                >
                    <Input
                        id={`${idPrefix}_ends_at`}
                        type="time"
                        value={form.data.ends_at}
                        onChange={(event) =>
                            form.setData('ends_at', event.target.value)
                        }
                        required
                    />
                </Field>
                <Field
                    id={`${idPrefix}_tolerance`}
                    label="Tolerancia (min)"
                    hint="Cuánto puede llegar tarde sin que cuente como tardanza."
                    error={form.errors.tolerance_minutes}
                >
                    <Input
                        id={`${idPrefix}_tolerance`}
                        type="number"
                        inputMode="numeric"
                        min={0}
                        max={120}
                        value={form.data.tolerance_minutes}
                        onChange={(event) =>
                            form.setData(
                                'tolerance_minutes',
                                event.target.value,
                            )
                        }
                        required
                    />
                </Field>
            </div>
            <div className="flex gap-3">
                <Button type="submit" size="sm" disabled={form.processing}>
                    {shift === null ? 'Agregar turno' : 'Guardar'}
                </Button>
                {onDone && (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={onDone}
                    >
                        Cancelar
                    </Button>
                )}
            </div>
        </form>
    );
}
