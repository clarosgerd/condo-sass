import { Head, Link, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { TaskAttachments } from '@/components/tasks/task-attachments';
import { TaskDueDate, TaskStatusBadge } from '@/components/tasks/task-badges';
import { TaskComments, TaskHistory } from '@/components/tasks/task-comments';
import { LinkedRequests } from '@/components/tasks/linked-requests';
import { TaskShareDialog } from '@/components/tasks/task-share-dialog';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';
import {
    create as createExpense,
    show as showExpense,
} from '@/routes/condominium/billing/expenses';
import {
    archive,
    board,
    destroy,
    edit,
    restore,
    status,
} from '@/routes/condominium/tasks';
import {
    show as showFile,
    store as storeFile,
} from '@/routes/condominium/tasks/attachments';
import { edit as editRecurring } from '@/routes/condominium/tasks/recurring';
import type {
    FileLimits,
    LinkedRequest,
    Option,
    TaskAttachment,
    TaskComment,
    TaskDetail,
    TaskHistoryEntry,
    TaskShare,
} from '@/types';

type TaskExpenses = {
    total: number;
    can_add: boolean;
    expenses: {
        id: number;
        number: string;
        spent_on: string;
        description: string;
        supplier: string | null;
        amount: number;
    }[];
};

export default function TaskShow({
    task,
    statuses,
    attachments,
    comments,
    requests,
    history,
    limits,
    expenses,
    share,
    can,
}: {
    task: TaskDetail;
    /** Los estados que puede poner quien mira; vacío si no puede cambiarlo. */
    statuses: Option[];
    attachments: TaskAttachment[];
    comments: TaskComment[];
    history: TaskHistoryEntry[];
    requests: LinkedRequest[];
    limits: FileLimits;
    /** RE5 (EGR-06): lo gastado en la tarea; null si quien mira no ve los egresos. */
    expenses: TaskExpenses | null;
    /** TW2 (TAR-14): null si no es pública o quien mira no la administra. */
    share: TaskShare | null;
    can: {
        update: boolean;
        manage_archived: boolean;
        attach: boolean;
        comment: boolean;
        view_requests: boolean;
    };
}) {
    const { tenant } = useTenant();
    const [saving, setSaving] = useState(false);

    const change = (value: string) =>
        router.put(
            status(task.id).url,
            { status: value },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            },
        );

    return (
        <>
            <Head title={`Tarea ${task.number}`} />

            <div className="max-w-3xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={task.title}
                        description={`Tarea N.º ${task.number}`}
                    />
                    {can.update && (
                        <div className="flex flex-wrap gap-2">
                            {share && (
                                <TaskShareDialog share={share} task={task} />
                            )}
                            <Button variant="outline" asChild>
                                <Link href={edit(task.id)}>Editar</Link>
                            </Button>
                            <Button
                                variant="outline"
                                onClick={() =>
                                    router.post(archive(task.id).url)
                                }
                            >
                                Archivar
                            </Button>
                        </div>
                    )}
                </div>

                {task.archived_at && (
                    <section className="space-y-3 rounded-lg border border-dashed p-4 text-sm">
                        <p>
                            Archivada el{' '}
                            {formatDateTime(task.archived_at, tenant?.timezone)}
                            : no aparece en el tablero.
                        </p>
                        {can.manage_archived && (
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        router.post(restore(task.id).url)
                                    }
                                >
                                    Restaurar
                                </Button>
                                <Button
                                    variant="destructive"
                                    size="sm"
                                    onClick={() => {
                                        if (
                                            confirm(
                                                `¿Borrar para siempre la tarea ${task.number}? No se puede deshacer.`,
                                            )
                                        ) {
                                            router.delete(destroy(task.id).url);
                                        }
                                    }}
                                >
                                    Borrar para siempre
                                </Button>
                            </div>
                        )}
                    </section>
                )}

                <section className="space-y-3 rounded-lg border p-4">
                    <div className="flex items-center gap-2 text-sm">
                        <span className="text-muted-foreground">Estado</span>
                        <TaskStatusBadge task={task} />
                    </div>
                    {statuses.length > 0 && (
                        <div className="flex flex-wrap gap-2">
                            {statuses
                                .filter(
                                    (option) => option.value !== task.status,
                                )
                                .map((option) => (
                                    <Button
                                        key={option.value}
                                        variant="outline"
                                        size="sm"
                                        disabled={saving}
                                        onClick={() => change(option.value)}
                                    >
                                        Pasar a «{option.label}»
                                    </Button>
                                ))}
                        </div>
                    )}
                    {statuses.length > 0 && !can.update && (
                        <p className="text-sm text-muted-foreground">
                            Cuando termines, pasala a «En revisión»: la
                            administración la revisa y la finaliza.
                        </p>
                    )}
                </section>

                {task.description && (
                    <p className="text-sm leading-relaxed whitespace-pre-line">
                        {task.description}
                    </p>
                )}

                <dl className="grid gap-4 text-sm sm:grid-cols-2">
                    <Item label="Categoría">
                        {task.category}
                        {task.category_kind && (
                            <span className="text-muted-foreground">
                                {' '}
                                · {task.category_kind}
                            </span>
                        )}
                    </Item>
                    <Item label="Ubicación">{task.location ?? '—'}</Item>
                    <Item label="Responsable">
                        {task.assignee ?? 'Sin asignar'}
                    </Item>
                    <Item label="Prioridad">{task.priority_label}</Item>
                    <Item label="Vence">
                        <TaskDueDate task={task} />
                    </Item>
                    <Item label="Creada">
                        {formatDateTime(task.created_at, tenant?.timezone)}
                        {task.creator && ` · ${task.creator}`}
                    </Item>
                    {task.recurring && (
                        <Item label="Recurrente">
                            {task.recurring.id === null ? (
                                task.recurring.label
                            ) : (
                                <Link
                                    href={editRecurring(task.recurring.id)}
                                    className="hover:underline"
                                >
                                    {task.recurring.label}
                                </Link>
                            )}
                        </Item>
                    )}
                    <Item label="Visible para los residentes">
                        {task.is_public ? 'Sí' : 'No'}
                    </Item>
                    {task.shared_with &&
                        (task.shared_with.staff.length > 0 ||
                            task.shared_with.units.length > 0) && (
                            <Item label="Compartida con">
                                {[
                                    ...task.shared_with.staff,
                                    ...(task.shared_with.units.length > 0
                                        ? [
                                              `${task.shared_with.units.length === 1 ? 'la vivienda' : 'las viviendas'} ${task.shared_with.units.join(', ')}`,
                                          ]
                                        : []),
                                ].join(' · ')}
                            </Item>
                        )}
                    {task.completed_at && (
                        <Item label="Finalizada">
                            {formatDateTime(
                                task.completed_at,
                                tenant?.timezone,
                            )}
                        </Item>
                    )}
                </dl>

                {task.notes && (
                    <section className="space-y-1 text-sm">
                        <h2 className="text-muted-foreground">Observaciones</h2>
                        <p className="whitespace-pre-line">{task.notes}</p>
                    </section>
                )}

                {expenses && (
                    <section className="space-y-3" data-task-expenses>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="font-medium">
                                Gastos ·{' '}
                                {formatMoney(expenses.total, tenant?.currency)}
                            </h2>
                            {expenses.can_add && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link
                                        href={createExpense({
                                            query: { task: task.id },
                                        })}
                                    >
                                        Registrar un gasto
                                    </Link>
                                </Button>
                            )}
                        </div>
                        {expenses.expenses.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Todavía no hay egresos aplicados a esta tarea.
                            </p>
                        ) : (
                            <ul className="divide-y rounded-lg border text-sm">
                                {expenses.expenses.map((expense) => (
                                    <li
                                        key={expense.id}
                                        className="flex flex-wrap items-center justify-between gap-2 px-4 py-2"
                                    >
                                        <span>
                                            <Link
                                                href={showExpense(expense.id)}
                                                className="font-medium hover:underline"
                                            >
                                                {expense.number}
                                            </Link>{' '}
                                            · {formatDate(expense.spent_on)} ·{' '}
                                            {expense.description}
                                            {expense.supplier && (
                                                <span className="text-muted-foreground">
                                                    {' '}
                                                    · {expense.supplier}
                                                </span>
                                            )}
                                        </span>
                                        <span className="whitespace-nowrap">
                                            {formatMoney(
                                                expense.amount,
                                                tenant?.currency,
                                            )}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                )}

                <TaskAttachments
                    attachments={attachments}
                    limits={limits}
                    fileUrl={(id) => showFile([task.id, id]).url}
                    storeUrl={can.attach ? storeFile(task.id).url : undefined}
                />
                <LinkedRequests
                    requests={requests}
                    limits={limits}
                    canOpen={can.view_requests}
                />
                <TaskComments
                    taskId={task.id}
                    comments={comments}
                    canComment={can.comment}
                />
                <TaskHistory history={history} />
            </div>
        </>
    );
}

function Item({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium">{children}</dd>
        </div>
    );
}

TaskShow.layout = {
    breadcrumbs: [{ title: 'Tareas', href: board() }],
};
