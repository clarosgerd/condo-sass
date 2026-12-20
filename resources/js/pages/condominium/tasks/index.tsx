import { Head, Link } from '@inertiajs/react';
import type { Column } from '@/components/data-table';
import { DataTable, useListing } from '@/components/data-table';
import { TaskDueDate, TaskStatusBadge } from '@/components/tasks/task-badges';
import type { TaskFilterValues } from '@/components/tasks/task-filters';
import { TaskFilters } from '@/components/tasks/task-filters';
import { TasksHeader } from '@/components/tasks/tasks-header';
import { index, show } from '@/routes/condominium/tasks';
import type { Option, Paginated, TaskRow } from '@/types';

export default function TasksIndex({
    tasks,
    filters,
    statuses,
    priorities,
    categories,
    assignees,
    pending,
    can,
}: {
    tasks: Paginated<TaskRow>;
    filters: TaskFilterValues;
    statuses: Option[];
    priorities: Option[];
    categories: Option[];
    assignees: Option[];
    pending: number;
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

    return (
        <>
            <Head title="Tareas" />

            <div className="space-y-6 p-4">
                <TasksHeader active="list" pending={pending} can={can} />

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
                        <TaskFilters
                            filters={filters}
                            apply={apply}
                            statuses={statuses}
                            categories={categories}
                            priorities={priorities}
                            assignees={assignees}
                        />
                    }
                />
            </div>
        </>
    );
}

TasksIndex.layout = {
    breadcrumbs: [{ title: 'Tareas', href: index() }],
};
