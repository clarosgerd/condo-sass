import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index, show, store, update } from '@/routes/condominium/tasks';
import type { Option, TaskFormData } from '@/types';

export default function TaskForm({
    task,
    priorities,
    categories,
    locations,
    assignees,
}: {
    task: TaskFormData | null;
    priorities: Option[];
    categories: Option[];
    locations: Option[];
    assignees: Option[];
}) {
    const form = useForm({
        title: task?.title ?? '',
        description: task?.description ?? '',
        category_id: String(task?.category_id ?? ''),
        location_id: String(task?.location_id ?? ''),
        assignee_id: String(task?.assignee_id ?? ''),
        priority: task?.priority ?? 'medium',
        due_date: task?.due_date ?? '',
        notes: task?.notes ?? '',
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
                    description="La ven la administración, el directorio y la persona responsable."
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
