import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { TicketBadges } from '@/components/support/ticket-badges';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import { create, index, show } from '@/routes/support';
import type { SupportTicketSummary } from '@/types';

/** SP1 (PLT-08): los pedidos de la administradora al soporte de la plataforma. */
export default function SupportIndex({
    tickets,
}: {
    tickets: SupportTicketSummary[];
}) {
    return (
        <>
            <Head title="Soporte" />

            <div className="max-w-3xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Soporte"
                        description="Escribinos si no sabés cómo hacer algo, si algo falla o si querés pedir un cambio. Te respondemos acá y por correo."
                    />
                    <Button asChild>
                        <Link href={create()}>Nuevo pedido</Link>
                    </Button>
                </div>

                {tickets.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Todavía no nos escribiste.
                    </p>
                ) : (
                    <ul className="divide-y rounded-lg border text-sm">
                        {tickets.map((ticket) => (
                            <li key={ticket.id} data-ticket={ticket.id}>
                                <Link
                                    href={show(ticket.id)}
                                    className="flex flex-wrap items-start justify-between gap-2 p-4 hover:bg-accent/50"
                                >
                                    <span className="min-w-0 space-y-1">
                                        <span className="block font-medium">
                                            #{ticket.id} · {ticket.subject}
                                        </span>
                                        <span className="block text-muted-foreground">
                                            {[
                                                ticket.kind_label,
                                                ticket.organization,
                                                ticket.opened_by,
                                                formatDateTime(
                                                    ticket.last_message_at,
                                                ),
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                        {ticket.waiting && (
                                            <span className="block font-medium text-primary">
                                                Te respondimos
                                            </span>
                                        )}
                                    </span>
                                    <TicketBadges ticket={ticket} />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

SupportIndex.layout = {
    breadcrumbs: [{ title: 'Soporte', href: index() }],
};
