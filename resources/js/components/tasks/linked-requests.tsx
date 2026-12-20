import { Link } from '@inertiajs/react';
import { TaskAttachments } from '@/components/tasks/task-attachments';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime } from '@/lib/format';
import { show as showFile } from '@/routes/condominium/requests/attachments';
import { show } from '@/routes/condominium/tasks/requests';
import type { FileLimits, LinkedRequest } from '@/types';

/** T2: lo que avisaron los residentes sobre esta tarea, con sus fotos. */
export function LinkedRequests({
    requests,
    limits,
    canOpen,
}: {
    requests: LinkedRequest[];
    limits: FileLimits;
    canOpen: boolean;
}) {
    const { tenant } = useTenant();

    if (requests.length === 0) {
        return null;
    }

    return (
        <section className="space-y-3 text-sm">
            <h2 className="font-medium">Avisos de los residentes</h2>
            <ul className="space-y-3">
                {requests.map((request) => (
                    <li
                        key={request.id}
                        className="space-y-2 rounded-lg border p-3"
                    >
                        <p className="font-medium">
                            {canOpen ? (
                                <Link
                                    href={show(request.id)}
                                    className="hover:underline"
                                >
                                    {request.title}
                                </Link>
                            ) : (
                                request.title
                            )}
                        </p>
                        <p className="text-muted-foreground">
                            {request.user && `${request.user} · `}
                            {formatDateTime(
                                request.created_at,
                                tenant?.timezone,
                            )}
                        </p>
                        {request.description && (
                            <p className="break-words whitespace-pre-line">
                                {request.description}
                            </p>
                        )}
                        <TaskAttachments
                            attachments={request.attachments}
                            limits={limits}
                            fileUrl={(id) => showFile([request.id, id]).url}
                        />
                    </li>
                ))}
            </ul>
        </section>
    );
}
