import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { TaskAttachments } from '@/components/tasks/task-attachments';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime } from '@/lib/format';
import { show as showFile } from '@/routes/condominium/requests/attachments';
import { board, create, show as showTask } from '@/routes/condominium/tasks';
import { archive, index, link } from '@/routes/condominium/tasks/requests';
import type { FileLimits, InboxRequest, Option, TaskAttachment } from '@/types';

/** T2 (TAR-07): una solicitud, y cómo responderla. */
export default function InboxRequestShow({
    request,
    attachments,
    limits,
    tasks,
    can,
}: {
    request: InboxRequest & {
        description: string | null;
        archive_reason: string | null;
        units: string[];
    };
    attachments: TaskAttachment[];
    limits: FileLimits;
    /** Las tareas abiertas a las que se puede unir. */
    tasks: Option[];
    can: { resolve: boolean };
}) {
    const { tenant } = useTenant();
    const linking = useForm({ task_id: '' });
    const archiving = useForm({ reason: '' });

    const submitLink = (event: FormEvent) => {
        event.preventDefault();
        linking.put(link(request.id).url, {
            preserveScroll: true,
            onSuccess: () => linking.reset(),
        });
    };

    const submitArchive = (event: FormEvent) => {
        event.preventDefault();
        archiving.post(archive(request.id).url, {
            preserveScroll: true,
            onSuccess: () => archiving.reset(),
        });
    };

    return (
        <>
            <Head title={request.title} />

            <div className="max-w-3xl space-y-6 p-4">
                <Heading
                    title={request.title}
                    description={[
                        request.category,
                        request.location,
                        formatDateTime(request.created_at, tenant?.timezone),
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                />

                <section className="space-y-2 rounded-lg border p-4 text-sm">
                    <Badge variant="secondary">{request.status_label}</Badge>
                    {request.task && (
                        <p>
                            Tarea{' '}
                            <Link
                                href={showTask(request.task.id)}
                                className="font-medium hover:underline"
                            >
                                {request.task.number} · {request.task.title}
                            </Link>
                        </p>
                    )}
                    {request.archive_reason && (
                        <p className="whitespace-pre-line">
                            Motivo: {request.archive_reason}
                        </p>
                    )}
                    {can.resolve && (
                        <p>
                            La envió {request.user ?? 'una cuenta borrada'}
                            {request.units.length > 0 &&
                                ` (${request.units.join(', ')})`}
                            . Solo la administración ve este dato.
                        </p>
                    )}
                </section>

                {request.description && (
                    <p className="text-sm leading-relaxed break-words whitespace-pre-line">
                        {request.description}
                    </p>
                )}

                <TaskAttachments
                    attachments={attachments}
                    limits={limits}
                    fileUrl={(id) => showFile([request.id, id]).url}
                />

                {can.resolve && (
                    <section className="space-y-6 rounded-lg border p-4">
                        {request.task === null && (
                            <Button asChild>
                                <Link
                                    href={create({
                                        query: { solicitud: request.id },
                                    })}
                                >
                                    Crear tarea
                                </Link>
                            </Button>
                        )}

                        {tasks.length > 0 && (
                            <form
                                onSubmit={submitLink}
                                className="flex flex-wrap items-end gap-3"
                            >
                                <div className="min-w-0 flex-1 basis-64">
                                    <Field
                                        id="task_id"
                                        label={
                                            request.task === null
                                                ? 'O unirla a una tarea que ya existe'
                                                : 'Pasarla a otra tarea'
                                        }
                                        error={linking.errors.task_id}
                                    >
                                        <NativeSelect
                                            id="task_id"
                                            value={linking.data.task_id}
                                            onChange={(event) =>
                                                linking.setData(
                                                    'task_id',
                                                    event.target.value,
                                                )
                                            }
                                            required
                                        >
                                            <option value="">
                                                Elegí una tarea
                                            </option>
                                            {tasks.map((task) => (
                                                <option
                                                    key={task.value}
                                                    value={task.value}
                                                >
                                                    {task.label}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    </Field>
                                </div>
                                <Button
                                    type="submit"
                                    variant="outline"
                                    disabled={linking.processing}
                                >
                                    Unir
                                </Button>
                            </form>
                        )}

                        {request.task === null &&
                            request.archive_reason === null && (
                                <form
                                    onSubmit={submitArchive}
                                    className="flex flex-wrap items-end gap-3"
                                >
                                    <div className="min-w-0 flex-1 basis-64">
                                        <Field
                                            id="reason"
                                            label="O archivarla con un motivo"
                                            error={archiving.errors.reason}
                                        >
                                            <Input
                                                id="reason"
                                                value={archiving.data.reason}
                                                onChange={(event) =>
                                                    archiving.setData(
                                                        'reason',
                                                        event.target.value,
                                                    )
                                                }
                                                maxLength={500}
                                                placeholder="Lo lee quien la envió"
                                                required
                                            />
                                        </Field>
                                    </div>
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        disabled={archiving.processing}
                                    >
                                        Archivar
                                    </Button>
                                </form>
                            )}
                    </section>
                )}
            </div>
        </>
    );
}

InboxRequestShow.layout = {
    breadcrumbs: [
        { title: 'Tareas', href: board() },
        { title: 'Solicitudes', href: index() },
    ],
};
