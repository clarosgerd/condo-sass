import { Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import { TaskAttachments } from '@/components/tasks/task-attachments';
import { Badge } from '@/components/ui/badge';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime } from '@/lib/format';
import { index } from '@/routes/condominium/requests';
import { show, store } from '@/routes/condominium/requests/attachments';
import type { FileLimits, ResidentRequest, TaskAttachment } from '@/types';

/** T1 (TAR-06): una solicitud mía y en qué quedó. */
export default function RequestShow({
    request,
    attachments,
    limits,
    can,
}: {
    request: ResidentRequest;
    attachments: TaskAttachment[];
    limits: FileLimits;
    can: { attach: boolean };
}) {
    const { tenant } = useTenant();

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
                    {request.archive_reason && (
                        <p className="whitespace-pre-line">
                            Respuesta de la administración:{' '}
                            {request.archive_reason}
                        </p>
                    )}
                    {can.attach && (
                        <p className="text-muted-foreground">
                            La administración todavía no la respondió.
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
                    fileUrl={(id) => show([request.id, id]).url}
                    storeUrl={can.attach ? store(request.id).url : undefined}
                />
            </div>
        </>
    );
}

RequestShow.layout = {
    breadcrumbs: [{ title: 'Solicitudes', href: index() }],
};
