import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { useListing } from '@/components/data-table';
import { TaskDueDate } from '@/components/tasks/task-badges';
import type { TaskFilterValues } from '@/components/tasks/task-filters';
import { TaskFilters } from '@/components/tasks/task-filters';
import { TasksHeader } from '@/components/tasks/tasks-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { board, index, show, status } from '@/routes/condominium/tasks';
import type { Option, TaskColumn } from '@/types';

/**
 * R3 (TAR-01, TAR-09): una columna por estado; en el teléfono, una debajo de la otra. El estado se
 * cambia con el botón de cada tarjeta.
 */
export default function TasksBoard({
    columns,
    done_days,
    filters,
    priorities,
    categories,
    assignees,
    pending,
    can,
}: {
    columns: TaskColumn[];
    done_days: number;
    filters: TaskFilterValues;
    priorities: Option[];
    categories: Option[];
    assignees: Option[];
    pending: number;
    can: { view_all: boolean; create: boolean };
}) {
    const apply = useListing(board().url, filters);

    return (
        <>
            <Head title="Tareas" />

            <div className="space-y-6 p-4">
                <TasksHeader active="board" pending={pending} can={can} />

                <div className="flex flex-wrap gap-3">
                    <TaskFilters
                        filters={filters}
                        apply={apply}
                        categories={categories}
                        priorities={priorities}
                        assignees={assignees}
                    />
                </div>

                <div className="grid items-start gap-4 md:grid-cols-2 xl:grid-cols-4">
                    {columns.map((column) => (
                        <section
                            key={column.status}
                            data-column={column.status}
                            aria-label={column.label}
                            className="space-y-3 rounded-lg bg-muted/50 p-3"
                        >
                            <h2 className="flex items-center justify-between text-sm font-medium">
                                {column.label}
                                <span className="text-muted-foreground tabular-nums">
                                    {column.total}
                                </span>
                            </h2>
                            {column.tasks.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Ninguna.
                                </p>
                            ) : (
                                <ul className="space-y-3">
                                    {column.tasks.map((task) => (
                                        <Card
                                            key={task.id}
                                            task={task}
                                            showAssignee={can.view_all}
                                        />
                                    ))}
                                </ul>
                            )}
                            {column.total > column.tasks.length && (
                                <Link
                                    href={index({
                                        query: { status: column.status },
                                    })}
                                    className="block text-sm font-medium hover:underline"
                                >
                                    Ver las {column.total} en la lista
                                </Link>
                            )}
                            {column.status === 'done' && (
                                <p className="text-xs text-muted-foreground">
                                    Las de los últimos {done_days} días. Las
                                    demás están en la lista.
                                </p>
                            )}
                        </section>
                    ))}
                </div>
            </div>
        </>
    );
}

function Card({
    task,
    showAssignee,
}: {
    task: TaskColumn['tasks'][number];
    showAssignee: boolean;
}) {
    const [saving, setSaving] = useState(false);
    const { next } = task;

    return (
        <li className="space-y-2 rounded-lg border bg-background p-3 text-sm">
            <div className="flex items-start justify-between gap-2">
                <Link
                    href={show(task.id)}
                    className="font-medium hover:underline"
                >
                    <span className="text-muted-foreground tabular-nums">
                        {task.number}
                    </span>{' '}
                    {task.title}
                </Link>
                {task.priority === 'high' && (
                    <Badge variant="destructive">Alta</Badge>
                )}
            </div>
            <p className="text-muted-foreground">
                {[task.category, task.location].filter(Boolean).join(' · ')}
            </p>
            {showAssignee && <p>{task.assignee ?? 'Sin asignar'}</p>}
            {task.status !== 'done' && task.due_date !== null && (
                <p>
                    <TaskDueDate task={task} />
                </p>
            )}
            {next && (
                <Button
                    variant="outline"
                    size="sm"
                    className="w-full"
                    disabled={saving}
                    aria-label={`${next.label}: ${task.title}`}
                    onClick={() =>
                        router.put(
                            status(task.id).url,
                            { status: next.value },
                            {
                                preserveScroll: true,
                                onStart: () => setSaving(true),
                                onFinish: () => setSaving(false),
                            },
                        )
                    }
                >
                    {next.label}
                </Button>
            )}
        </li>
    );
}

TasksBoard.layout = {
    breadcrumbs: [{ title: 'Tareas', href: board() }],
};
