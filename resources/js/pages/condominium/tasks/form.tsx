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
import { index, show, store, update } from '@/routes/condominium/tasks';
import type { Option, TaskFormData, TaskViewersForm } from '@/types';

export default function TaskForm({
    task,
    request,
    priorities,
    categories,
    locations,
    assignees,
    viewers,
}: {
    task: TaskFormData | null;
    /** T2: la solicitud que se convierte en esta tarea. */
    request: {
        id: number;
        title: string;
        description: string | null;
        category_id: number;
        location_id: number | null;
    } | null;
    priorities: Option[];
    categories: Option[];
    locations: Option[];
    assignees: Option[];
    viewers: TaskViewersForm;
}) {
    const initial = task ?? request;
    const form = useForm({
        title: initial?.title ?? '',
        description: initial?.description ?? '',
        category_id: String(initial?.category_id ?? ''),
        location_id: String(initial?.location_id ?? ''),
        assignee_id: String(task?.assignee_id ?? ''),
        priority: task?.priority ?? 'medium',
        due_date: task?.due_date ?? '',
        notes: task?.notes ?? '',
        // Lo que avisó un residente se responde a la vista de todos, salvo que se cambie.
        is_public: task?.is_public ?? request !== null,
        request_id: request?.id ?? null,
        staff_ids: viewers.staff_ids,
        unit_ids: viewers.unit_ids,
    });
    const title = task === null ? 'Nueva tarea' : `Editar tarea ${task.number}`;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (task === null) {
            form.post(store().url);
        } else {
            form.put(update(task.id).url);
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
                rows={4}
                maxLength={5000}
                className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
            />
        </Field>
    );

    return (
        <>
            <Head title={title} />

            <form onSubmit={submit} className="max-w-3xl space-y-6 p-4">
                <Heading
                    title={title}
                    description={
                        request === null
                            ? 'La ven la administración, el directorio y la persona responsable.'
                            : 'Creada desde una solicitud. Quien la envió va a ver en qué está.'
                    }
                />

                <Field id="title" label="Título" error={form.errors.title}>
                    <Input
                        id="title"
                        value={form.data.title}
                        onChange={(event) =>
                            form.setData('title', event.target.value)
                        }
                        maxLength={150}
                        placeholder="El ascensor no funciona"
                        autoFocus={task === null}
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
                    <Field
                        id="due_date"
                        label="Para cuándo"
                        error={form.errors.due_date}
                    >
                        <Input
                            id="due_date"
                            type="date"
                            value={form.data.due_date}
                            onChange={(event) =>
                                form.setData('due_date', event.target.value)
                            }
                        />
                    </Field>
                </div>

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
                            Visible para los residentes
                        </Label>
                        <p className="text-xs text-muted-foreground">
                            Ven el título, la categoría, la ubicación y en qué
                            está. No ven quién avisó, los comentarios ni los
                            archivos. No pongas nombres ni números de
                            departamento en el título.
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
                        {task === null ? 'Crear tarea' : 'Guardar'}
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={task === null ? index() : show(task.id)}>
                            Cancelar
                        </Link>
                    </Button>
                </div>
            </form>
        </>
    );
}

TaskForm.layout = {
    breadcrumbs: [{ title: 'Tareas', href: index() }],
};
