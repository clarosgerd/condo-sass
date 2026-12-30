import { Head, Link } from '@inertiajs/react';
import { useEffect } from 'react';
import Heading from '@/components/heading';
import { TaskStatusBadge } from '@/components/tasks/task-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime } from '@/lib/format';
import { create, index, show } from '@/routes/condominium/requests';
import type { Paginated, PublicTask, ResidentRequest } from '@/types';

/** T1 (TAR-06, TAR-10): mis solicitudes y lo que el condominio ya está atendiendo. */
export default function RequestsIndex({
    requests,
    tasks,
    done_days,
    highlight,
}: {
    requests: Paginated<ResidentRequest>;
    tasks: PublicTask[];
    done_days: number;
    /** TW2 (TAR-14): la tarea del enlace que compartió la administración. */
    highlight: number | null;
}) {
    const { tenant } = useTenant();
    const shared = tasks.find((task) => task.id === highlight);

    useEffect(() => {
        if (shared) {
            document
                .getElementById(`tarea-${shared.id}`)
                ?.scrollIntoView({ block: 'center' });
        }
    }, [shared]);
    const { current_page: page, last_page: last } = requests;

    return (
        <>
            <Head title="Solicitudes" />

            <div className="max-w-3xl space-y-8 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Solicitudes"
                        description="Avisá a la administración de algo roto o de un problema de convivencia, y seguí en qué quedó."
                    />
                    <Button asChild>
                        <Link href={create()}>Nueva solicitud</Link>
                    </Button>
                </div>

                <section className="space-y-3 text-sm">
                    <h2 className="text-base font-medium">Las que envié</h2>
                    {requests.data.length === 0 ? (
                        <p className="text-muted-foreground">
                            Todavía no enviaste ninguna.
                        </p>
                    ) : (
                        <ul className="space-y-3">
                            {requests.data.map((request) => (
                                <li
                                    key={request.id}
                                    className="space-y-1 rounded-lg border p-3"
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <Link
                                            href={show(request.id)}
                                            className="font-medium hover:underline"
                                        >
                                            {request.title}
                                        </Link>
                                        <Badge variant="secondary">
                                            {request.status_label}
                                        </Badge>
                                    </div>
                                    <p className="text-muted-foreground">
                                        {request.category} ·{' '}
                                        {formatDateTime(
                                            request.created_at,
                                            tenant?.timezone,
                                        )}
                                    </p>
                                    {request.archive_reason && (
                                        <p>{request.archive_reason}</p>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    {last > 1 && (
                        <div className="flex items-center gap-3">
                            {page > 1 && (
                                <Link
                                    href={index({ query: { page: page - 1 } })}
                                    className="hover:underline"
                                >
                                    Más nuevas
                                </Link>
                            )}
                            {page < last && (
                                <Link
                                    href={index({ query: { page: page + 1 } })}
                                    className="hover:underline"
                                >
                                    Más viejas
                                </Link>
                            )}
                        </div>
                    )}
                </section>

                <section className="space-y-3 text-sm">
                    <div>
                        <h2 className="text-base font-medium">
                            Lo que se está atendiendo
                        </h2>
                        <p className="text-muted-foreground">
                            Las tareas abiertas del condominio y las terminadas
                            en los últimos {done_days} días.
                        </p>
                    </div>
                    {highlight !== null && shared === undefined && (
                        <p className="rounded-md border bg-muted/40 p-3 text-muted-foreground">
                            La tarea del enlace ya no está en la lista: se
                            terminó hace más de {done_days} días o ya no es
                            pública.
                        </p>
                    )}
                    {tasks.length === 0 ? (
                        <p className="text-muted-foreground">
                            No hay ninguna para mostrar.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border">
                            {tasks.map((task) => (
                                <li
                                    key={task.id}
                                    id={`tarea-${task.id}`}
                                    data-highlight={
                                        task.id === highlight || undefined
                                    }
                                    className="flex items-start justify-between gap-2 p-3 data-highlight:bg-amber-50 data-highlight:ring-2 data-highlight:ring-amber-400 dark:data-highlight:bg-amber-950/40"
                                >
                                    <div>
                                        <p className="font-medium">
                                            {task.title}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {[task.category, task.location]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </p>
                                    </div>
                                    <TaskStatusBadge task={task} />
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

RequestsIndex.layout = {
    breadcrumbs: [{ title: 'Solicitudes', href: index() }],
};
