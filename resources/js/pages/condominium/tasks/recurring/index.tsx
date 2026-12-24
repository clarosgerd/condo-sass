import { Head, Link, router } from '@inertiajs/react';
import { TasksHeader } from '@/components/tasks/tasks-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDate, formatLongDay } from '@/lib/format';
import { show, index as tasks } from '@/routes/condominium/tasks';
import {
    create,
    edit,
    index,
    pause,
    resume,
} from '@/routes/condominium/tasks/recurring';
import type { RecurringTaskRow } from '@/types';

/** RC1 (TAR-12): las tareas recurrentes, con su regla y la próxima fecha. */
export default function RecurringTasks({
    recurring,
    pending,
    can,
}: {
    recurring: RecurringTaskRow[];
    pending: number;
    can: { view_all: boolean; create: boolean; manage: boolean };
}) {
    return (
        <>
            <Head title="Tareas recurrentes" />

            <div className="space-y-6 p-4">
                <TasksHeader active="recurring" pending={pending} can={can} />

                <div className="flex flex-wrap items-center justify-between gap-4">
                    <p className="max-w-2xl text-sm text-muted-foreground">
                        Lo que se repite: limpieza, revisión de bombas,
                        fumigación. Cada una crea su tarea sola, con la
                        anticipación que elijas, aunque la anterior siga
                        abierta.
                    </p>
                    {can.manage && (
                        <Button asChild variant="outline">
                            <Link href={create()}>Nueva recurrente</Link>
                        </Button>
                    )}
                </div>

                {recurring.length === 0 ? (
                    <p className="rounded-lg border p-6 text-center text-sm text-muted-foreground">
                        Todavía no hay tareas recurrentes.
                    </p>
                ) : (
                    <ul
                        className="divide-y rounded-lg border text-sm"
                        data-list="recurring"
                    >
                        {recurring.map((item) => (
                            <li
                                key={item.id}
                                className="flex flex-wrap items-start justify-between gap-3 px-4 py-3"
                            >
                                <div className="space-y-1">
                                    <p
                                        className={
                                            item.is_active
                                                ? 'font-medium'
                                                : 'font-medium text-muted-foreground'
                                        }
                                    >
                                        <span className="tabular-nums">
                                            {item.number}
                                        </span>{' '}
                                        · {item.title}
                                    </p>
                                    <p className="text-muted-foreground">
                                        {[
                                            item.rule,
                                            item.category,
                                            item.location,
                                            item.assignee ?? 'Sin asignar',
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </p>
                                    <p>
                                        {item.next !== null ? (
                                            <>
                                                Próxima:{' '}
                                                <span className="font-medium">
                                                    {formatLongDay(item.next)}
                                                </span>{' '}
                                                ({formatDate(item.next)})
                                                {item.lead_days > 0 &&
                                                    ` · se crea ${item.lead_days} ${item.lead_days === 1 ? 'día' : 'días'} antes`}
                                            </>
                                        ) : item.is_active ? (
                                            <span className="text-muted-foreground">
                                                Sin más fechas: terminó el{' '}
                                                {formatDate(item.ends_on)}.
                                            </span>
                                        ) : null}
                                    </p>
                                    {item.last !== null && (
                                        <p className="text-muted-foreground">
                                            Última creada:{' '}
                                            {item.last.task_id !== null ? (
                                                <Link
                                                    href={show(
                                                        item.last.task_id,
                                                    )}
                                                    className="hover:underline"
                                                >
                                                    tarea{' '}
                                                    {item.last.task_number}
                                                </Link>
                                            ) : (
                                                'tarea borrada'
                                            )}
                                            , para el{' '}
                                            {formatDate(item.last.occurs_on)}
                                        </p>
                                    )}
                                </div>
                                <div className="flex items-center gap-2">
                                    {!item.is_active && (
                                        <Badge variant="outline">Pausada</Badge>
                                    )}
                                    {can.manage && (
                                        <>
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    router.post(
                                                        (item.is_active
                                                            ? pause(item.id)
                                                            : resume(item.id)
                                                        ).url,
                                                    )
                                                }
                                            >
                                                {item.is_active
                                                    ? 'Pausar'
                                                    : 'Reactivar'}
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                asChild
                                            >
                                                <Link
                                                    href={edit(item.id)}
                                                    aria-label={`Editar ${item.number}`}
                                                >
                                                    Editar
                                                </Link>
                                            </Button>
                                        </>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

RecurringTasks.layout = {
    breadcrumbs: [
        { title: 'Tareas', href: tasks() },
        { title: 'Recurrentes', href: index() },
    ],
};
