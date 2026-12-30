import { Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Conversation } from '@/components/support/conversation';
import { ReplyForm } from '@/components/support/reply-form';
import { TicketBadges } from '@/components/support/ticket-badges';
import { formatDateTime } from '@/lib/format';
import { index, reply } from '@/routes/support';
import type { SupportTicketDetail } from '@/types';

/** SP1 (PLT-08): un pedido con su conversación. Escribir en uno resuelto lo vuelve a abrir. */
export default function SupportShow({
    ticket,
    max_files,
    max_kb,
}: {
    ticket: SupportTicketDetail;
    max_files: number;
    max_kb: number;
}) {
    const resolved = ticket.status === 'resolved';

    return (
        <>
            <Head title={`Pedido #${ticket.id}`} />

            <div className="max-w-3xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={`#${ticket.id} · ${ticket.subject}`}
                        description={[
                            ticket.kind_label,
                            ticket.organization,
                            ticket.condominium,
                            ticket.opened_by &&
                                `abierto por ${ticket.opened_by}`,
                            ticket.created_at &&
                                formatDateTime(ticket.created_at),
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    />
                    <TicketBadges ticket={ticket} />
                </div>

                <Conversation messages={ticket.messages} />

                <ReplyForm
                    action={reply(ticket.id).url}
                    label={resolved ? '¿Todavía te pasa?' : 'Responder'}
                    hint={
                        resolved
                            ? 'Lo dimos por resuelto. Si escribís, lo volvemos a abrir.'
                            : undefined
                    }
                    maxFiles={max_files}
                    maxKb={max_kb}
                />
            </div>
        </>
    );
}

SupportShow.layout = {
    breadcrumbs: [{ title: 'Soporte', href: index() }],
};
