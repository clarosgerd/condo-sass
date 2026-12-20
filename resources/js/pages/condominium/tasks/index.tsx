import { Head, Link } from '@inertiajs/react';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable, useListing } from '@/components/data-table';
import Heading from '@/components/heading';
import { TaskDueDate, TaskStatusBadge } from '@/components/tasks/task-badges';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { create, index, show } from '@/routes/condominium/tasks';
import type { Option, Paginated, TaskRow } from '@/types';

type Filters = ListingFilters & {
    status: string;
    category: number | null;
    priority: string | null;
    assignee: string;
};

export default function TasksIndex({
    tasks,
    filters,
    statuses,
    priorities,
    categories,
    assignees,
    can,
}: {
    tasks: Paginated<TaskRow>;
    filters: Filters;
    statuses: Option[];
    priorities: Option[];
    categories: Option[];
    assignees: Option[];
    can: { view_all: boolean; create: boolean };
}) {
    const url = index().url;
    const apply = useListing(url, filters);

    const columns: Column<TaskRow>[] = [
        {
            key: 'number',
            label: 'N.º',
            sortable: true,
            render: (task) => (
                <span className="tabular-nums">{task.number}</span>
            ),
        },
        {
            key: 'title',
            label: 'Tarea',
            render: (task) => (
                <>
                    <Link
                        href={show(task.id)}
                        className="font-medium hover:underline"
                    >
                        {task.title}
                    </Link>
                    <p className="text-muted-foreground">
                        {[task.category, task.location]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                </>
            ),
        },
        ...(can.view_all
            ? [
                  {
                      key: 'assignee',
                      label: 'Responsable',
                      render: (task: TaskRow) =>
                          task.assignee ?? (
                              <span className="text-muted-foreground">
                                  Sin asignar
                              </span>
                          ),
                  },
              ]
            : []),
        {
            key: 'priority',
            label: 'Prioridad',
            render: (task) => (
                <span className={task.priority === 'high' ? 'font-medium' : ''}>
                    {task.priority_label}
                </span>
            ),
        },
        {
            key: 'due_date',
            label: 'Vence',
            sortable: true,
            render: (task) => <TaskDueDate task={task} />,
        },
        {
            key: 'status',
            label: 'Estado',
            render: (task) => <TaskStatusBadge task={task} />,
        },
    ];

    const select = (
        key: 'status' | 'priority' | 'category' | 'assignee',
        label: string,
        all: string | null,
        options: Option[],
    ) => (
        <NativeSelect
            value={String(filters[key] ?? '')}
            onChange={(event) => apply({ [key]: event.target.value })}
            className="w-44"
            aria-label={label}
        >
            {all !== null && <option value="">{all}</option>}
            {options.map((option) => (
                <option key={option.value} value={option.value}>
                    {option.label}
                </option>
            ))}
        </NativeSelect>
    );

    return (
        <>
            <Head title="Tareas" />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Tareas"
                        description={
                            can.view_all
                                ? 'Lo que hay que arreglar o atender en el condominio, quién lo tiene y para cuándo.'
                                : 'Las tareas que tenés asignadas. Abrí una para avisar en qué está.'
                        }
                    />
                    {can.create && (
                        <Button asChild>
                            <Link href={create()}>Nueva tarea</Link>
                        </Button>
                    )}
                </div>

                <DataTable
                    exportType={can.view_all ? 'tasks.tasks' : undefined}
                    url={url}
                    rows={tasks}
                    columns={columns}
                    filters={filters}
                    rowKey={(task) => task.id}
                    searchPlaceholder="Buscar por número o texto"
                    emptyMessage={
                        can.view_all
                            ? 'No hay tareas abiertas.'
                            : 'No tenés tareas abiertas.'
                    }
                    filteredMessage="Ninguna tarea coincide con el filtro."
                    filtered={
                        filters.status !== 'open' ||
                        filters.category !== null ||
                        filters.priority !== null ||
                        filters.assignee !== ''
                    }
                    toolbar={
                        <>
                            {select('status', 'Estado', null, statuses)}
                            {select(
                                'category',
                                'Categoría',
                                'Toda categoría',
                                categories,
                            )}
                            {select(
                                'priority',
                                'Prioridad',
                                'Toda prioridad',
                                priorities,
                            )}
                            {can.view_all &&
                                select(
                                    'assignee',
                                    'Responsable',
                                    'Todo responsable',
                                    [
                                        { value: 'none', label: 'Sin asignar' },
                                        ...assignees,
                                    ],
                                )}
                        </>
                    }
                />
            </div>
        </>
    );
}

TasksIndex.layout = {
    breadcrumbs: [{ title: 'Tareas', href: index() }],
};
