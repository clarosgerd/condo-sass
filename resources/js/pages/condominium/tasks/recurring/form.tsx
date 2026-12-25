import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { TaskViewersFields } from '@/components/tasks/task-viewers-fields';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index as tasks } from '@/routes/condominium/tasks';
import { index, store, update } from '@/routes/condominium/tasks/recurring';
import type {
    Option,
    RecurrenceFrequency,
    RecurringTaskFormData,
    TaskViewersForm,
} from '@/types';

/** RC1 (TAR-12): alta y edición de una tarea recurrente. */
export default function RecurringTaskForm({
    recurring,
    today,
    frequencies,
    weekdays,
    max,
    priorities,
    categories,
    locations,
    assignees,
    viewers,
}: {
    recurring: RecurringTaskFormData | null;
    today: string;
    frequencies: Option[];
    weekdays: Option[];
    max: { interval: number; lead_days: number };
    priorities: Option[];
    categories: Option[];
    locations: Option[];
    assignees: Option[];
    viewers: TaskViewersForm;
}) {
    const form = useForm({
        title: recurring?.title ?? '',
        description: recurring?.description ?? '',
        category_id: String(recurring?.category_id ?? ''),
        location_id: String(recurring?.location_id ?? ''),
        assignee_id: String(recurring?.assignee_id ?? ''),
        priority: recurring?.priority ?? 'medium',
        notes: recurring?.notes ?? '',
        is_public: recurring?.is_public ?? false,
        frequency: (recurring?.frequency ?? 'weekly') as RecurrenceFrequency,
        workdays:
            recurring?.frequency === 'daily' &&
            (recurring.weekdays ?? []).length > 0,
        interval: String(recurring?.interval ?? 1),
        weekdays: recurring?.frequency === 'weekly' ? recurring.weekdays : [1],
        month_day: String(recurring?.month_day ?? 1),
        starts_on: recurring?.starts_on ?? today,
        ends_on: recurring?.ends_on ?? '',
        lead_days: String(recurring?.lead_days ?? 0),
        staff_ids: viewers.staff_ids,
        unit_ids: viewers.unit_ids,
    });
    const title =
        recurring === null
            ? 'Nueva tarea recurrente'
            : `Editar tarea recurrente ${recurring.number}`;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (recurring === null) {
            form.post(store().url);
        } else {
            form.put(update(recurring.id).url);
        }
    };

    const select = (
        key: 'category_id' | 'location_id' | 'assignee_id' | 'priority',
        label: string,
        empty: string | null,
        options: Option[],
    ) => (
        <Field id={key} label={label} error={form.errors[key]}>
            <NativeSelect
                id={key}
                value={form.data[key]}
                onChange={(event) =>
                    form.setData(
                        (data) =>
                            ({
                                ...data,
                                [key]: event.target.value,
                            }) as typeof data,
                    )
                }
                required={key === 'category_id'}
            >
                {empty !== null && <option value="">{empty}</option>}
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </NativeSelect>
        </Field>
    );

    const text = (
        key: 'description' | 'notes',
        label: string,
        hint?: string,
    ) => (
        <Field id={key} label={label} hint={hint} error={form.errors[key]}>
            <textarea
                id={key}
                value={form.data[key]}
                onChange={(event) => form.setData(key, event.target.value)}
                rows={3}
                maxLength={5000}
                className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
            />
        </Field>
    );

    const toggleDay = (day: number, checked: boolean) =>
        form.setData(
            'weekdays',
            checked
                ? [...form.data.weekdays, day].sort((a, b) => a - b)
                : form.data.weekdays.filter((value) => value !== day),
        );

    const unit =
        form.data.frequency === 'weekly'
            ? { every: 'Cada cuántas semanas', all: 'todas las semanas' }
            : { every: 'Cada cuántos meses', all: 'todos los meses' };

    return (
        <>
            <Head title={title} />

            <form onSubmit={submit} className="max-w-3xl space-y-6 p-4">
                <Heading
                    title={title}
                    description="Cada vez que toca, se crea una tarea con estos datos. Cambiarla no toca las tareas que ya se crearon."
                />

                <Field id="title" label="Título" error={form.errors.title}>
                    <Input
                        id="title"
                        value={form.data.title}
                        onChange={(event) =>
                            form.setData('title', event.target.value)
                        }
                        maxLength={150}
                        placeholder="Limpieza de tanques de agua"
                        autoFocus={recurring === null}
                        required
                    />
                </Field>

                {text('description', 'Descripción')}

                <div className="grid gap-6 sm:grid-cols-2">
                    {select(
                        'category_id',
                        'Categoría',
                        'Elegí una categoría',
                        categories,
                    )}
                    {select(
                        'location_id',
                        'Ubicación',
                        'Sin ubicación',
                        locations,
                    )}
                    {select(
                        'assignee_id',
                        'Responsable',
                        'Sin asignar',
                        assignees,
                    )}
                    {select('priority', 'Prioridad', null, priorities)}
                </div>

                <fieldset
                    className="space-y-4 rounded-lg border p-4"
                    data-form="rule"
                >
                    <legend className="px-1 font-medium">
                        Cuándo se repite
                    </legend>

                    <div className="grid items-start gap-6 sm:grid-cols-2">
                        <Field
                            id="frequency"
                            label="Frecuencia"
                            error={form.errors.frequency}
                        >
                            <NativeSelect
                                id="frequency"
                                value={form.data.frequency}
                                onChange={(event) =>
                                    form.setData(
                                        'frequency',
                                        event.target
                                            .value as RecurrenceFrequency,
                                    )
                                }
                            >
                                {frequencies.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>

                        {form.data.frequency !== 'daily' && (
                            <Field
                                id="interval"
                                label={unit.every}
                                hint={`1 = ${unit.all}. Se cuenta desde la fecha de arranque.`}
                                error={form.errors.interval}
                            >
                                <Input
                                    id="interval"
                                    type="number"
                                    min={1}
                                    max={max.interval}
                                    value={form.data.interval}
                                    onChange={(event) =>
                                        form.setData(
                                            'interval',
                                            event.target.value,
                                        )
                                    }
                                    required
                                />
                            </Field>
                        )}
                    </div>

                    {form.data.frequency === 'daily' && (
                        <div className="flex items-center gap-3">
                            <Checkbox
                                id="workdays"
                                checked={form.data.workdays}
                                onCheckedChange={(checked) =>
                                    form.setData('workdays', checked === true)
                                }
                            />
                            <Label htmlFor="workdays">
                                Solo de lunes a viernes
                            </Label>
                        </div>
                    )}

                    {form.data.frequency === 'weekly' && (
                        <Field
                            id="weekdays"
                            label="Qué días"
                            error={form.errors.weekdays}
                        >
                            <div className="flex flex-wrap gap-4">
                                {weekdays.map((option) => {
                                    const day = Number(option.value);

                                    return (
                                        <div
                                            key={option.value}
                                            className="flex items-center gap-2"
                                        >
                                            <Checkbox
                                                id={`weekday-${day}`}
                                                checked={form.data.weekdays.includes(
                                                    day,
                                                )}
                                                onCheckedChange={(checked) =>
                                                    toggleDay(
                                                        day,
                                                        checked === true,
                                                    )
                                                }
                                            />
                                            <Label htmlFor={`weekday-${day}`}>
                                                {option.label}
                                            </Label>
                                        </div>
                                    );
                                })}
                            </div>
                        </Field>
                    )}

                    {form.data.frequency === 'monthly' && (
                        <Field
                            id="month_day"
                            label="Qué día del mes"
                            hint="Si el mes no tiene ese día (31, o 29 a 31 en febrero), el último del mes."
                            error={form.errors.month_day}
                        >
                            <NativeSelect
                                id="month_day"
                                value={form.data.month_day}
                                onChange={(event) =>
                                    form.setData(
                                        'month_day',
                                        event.target.value,
                                    )
                                }
                            >
                                {Array.from({ length: 31 }, (_, i) => (
                                    <option key={i + 1} value={String(i + 1)}>
                                        {i + 1}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    )}

                    <div className="grid items-start gap-6 sm:grid-cols-3">
                        <Field
                            id="starts_on"
                            label="Desde"
                            error={form.errors.starts_on}
                        >
                            <Input
                                id="starts_on"
                                type="date"
                                value={form.data.starts_on}
                                onChange={(event) =>
                                    form.setData(
                                        'starts_on',
                                        event.target.value,
                                    )
                                }
                                required
                            />
                        </Field>
                        <Field
                            id="ends_on"
                            label="Hasta"
                            hint="Vacío: sin final."
                            error={form.errors.ends_on}
                        >
                            <Input
                                id="ends_on"
                                type="date"
                                value={form.data.ends_on}
                                min={form.data.starts_on}
                                onChange={(event) =>
                                    form.setData('ends_on', event.target.value)
                                }
                            />
                        </Field>
                        <Field
                            id="lead_days"
                            label="Días de anticipación"
                            hint="Cuántos días antes aparece la tarea. 0 = el mismo día."
                            error={form.errors.lead_days}
                        >
                            <Input
                                id="lead_days"
                                type="number"
                                min={0}
                                max={max.lead_days}
                                value={form.data.lead_days}
                                onChange={(event) =>
                                    form.setData(
                                        'lead_days',
                                        event.target.value,
                                    )
                                }
                                required
                            />
                        </Field>
                    </div>
                </fieldset>

                {text(
                    'notes',
                    'Observaciones',
                    'Datos para quien la resuelve: teléfono del técnico, repuestos, garantía.',
                )}

                <div className="flex items-start gap-3">
                    <Checkbox
                        id="is_public"
                        checked={form.data.is_public}
                        onCheckedChange={(checked) =>
                            form.setData('is_public', checked === true)
                        }
                    />
                    <div className="space-y-1">
                        <Label htmlFor="is_public">
                            Las tareas son visibles para los residentes
                        </Label>
                        <p className="text-xs text-muted-foreground">
                            Ven el título, la categoría, la ubicación y en qué
                            está. Sirve para avisar, por ejemplo, de una
                            fumigación.
                        </p>
                    </div>
                </div>

                {!form.data.is_public && (
                    <TaskViewersFields
                        staff={assignees.filter(
                            (person) => person.value !== form.data.assignee_id,
                        )}
                        units={viewers.units}
                        staffIds={form.data.staff_ids}
                        unitIds={form.data.unit_ids}
                        onChange={(key, ids) => form.setData(key, ids)}
                        errors={{
                            staff_ids: form.errors.staff_ids,
                            unit_ids: form.errors.unit_ids,
                        }}
                    />
                )}

                <div className="flex gap-2">
                    <Button type="submit" disabled={form.processing}>
                        {recurring === null ? 'Crear' : 'Guardar'}
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={index()}>Cancelar</Link>
                    </Button>
                </div>
            </form>
        </>
    );
}

RecurringTaskForm.layout = {
    breadcrumbs: [
        { title: 'Tareas', href: tasks() },
        { title: 'Recurrentes', href: index() },
    ],
};
