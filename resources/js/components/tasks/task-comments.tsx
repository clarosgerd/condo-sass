import { router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime } from '@/lib/format';
import { destroy, store } from '@/routes/condominium/tasks/comments';
import type { TaskComment, TaskHistoryEntry } from '@/types';

/** S2 (TAR-05): la conversación de la tarea, de lo más viejo a lo más nuevo. */
export function TaskComments({
    taskId,
    comments,
    canComment,
}: {
    taskId: number;
    comments: TaskComment[];
    canComment: boolean;
}) {
    const { tenant } = useTenant();
    const form = useForm({ body: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(store(taskId).url, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <section className="space-y-3 text-sm">
            <h2 className="font-medium">Comentarios</h2>

            {comments.length === 0 ? (
                <p className="text-muted-foreground">
                    Todavía no hay comentarios.
                </p>
            ) : (
                <ul className="space-y-3">
                    {comments.map((comment) => (
                        <li
                            key={comment.id}
                            className="space-y-1 rounded-lg border p-3"
                        >
                            <div className="flex items-center justify-between gap-2">
                                <p>
                                    <span className="font-medium">
                                        {comment.user ?? 'Cuenta borrada'}
                                    </span>{' '}
                                    <span className="text-muted-foreground">
                                        ·{' '}
                                        {formatDateTime(
                                            comment.created_at,
                                            tenant?.timezone,
                                        )}
                                    </span>
                                </p>
                                {comment.can_delete && (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => {
                                            if (
                                                confirm(
                                                    '¿Borrar este comentario?',
                                                )
                                            ) {
                                                router.delete(
                                                    destroy([
                                                        taskId,
                                                        comment.id,
                                                    ]).url,
                                                    { preserveScroll: true },
                                                );
                                            }
                                        }}
                                    >
                                        Borrar
                                    </Button>
                                )}
                            </div>
                            <p className="break-words whitespace-pre-line">
                                {comment.body}
                            </p>
                        </li>
                    ))}
                </ul>
            )}

            {canComment && (
                <form onSubmit={submit} className="space-y-2">
                    <textarea
                        name="body"
                        rows={3}
                        maxLength={2000}
                        required
                        value={form.data.body}
                        onChange={(event) =>
                            form.setData('body', event.target.value)
                        }
                        placeholder="Escribí un comentario"
                        aria-label="Comentario"
                        className="w-full rounded-md border bg-transparent px-3 py-2 text-base md:text-sm"
                    />
                    {form.errors.body && (
                        <p role="alert" className="text-destructive">
                            {form.errors.body}
                        </p>
                    )}
                    <Button type="submit" size="sm" disabled={form.processing}>
                        Comentar
                    </Button>
                </form>
            )}
        </section>
    );
}

/** S2: qué cambió, quién y cuándo. Cerrado hasta que alguien lo abre. */
export function TaskHistory({ history }: { history: TaskHistoryEntry[] }) {
    const { tenant } = useTenant();

    return (
        <details className="text-sm">
            <summary className="cursor-pointer font-medium">Historial</summary>
            <ul className="mt-3 space-y-3 border-l pl-4">
                {history.map((entry) => (
                    <li key={entry.id}>
                        <p>{entry.changes.join(' ')}</p>
                        <p className="text-muted-foreground">
                            {entry.who ?? 'Sistema'} ·{' '}
                            {formatDateTime(entry.at, tenant?.timezone)}
                        </p>
                    </li>
                ))}
            </ul>
        </details>
    );
}
