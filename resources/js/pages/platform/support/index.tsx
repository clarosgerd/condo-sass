import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { TicketBadges } from '@/components/support/ticket-badges';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import { index, show } from '@/routes/platform/support';
import type { SupportChoice, SupportTicketSummary } from '@/types';

/**
 * SP1 (PLT-08): la bandeja de soporte. Sin filtro muestra lo pendiente (abierto y en curso), primero lo
 * que espera respuesta y por prioridad.
 */
export default function PlatformSupportIndex({
    status,
    statuses,
    counts,
    tickets,
    inbox,
}: {
    status: string | null;
    statuses: SupportChoice[];
    counts: Record<string, number>;
    tickets: SupportTicketSummary[];
    inbox: boolean;
}) {
    const pending = (counts.open ?? 0) + (counts.in_progress ?? 0);

    return (
        <>
            <Head title="Soporte" />

            <div className="max-w-4xl space-y-6 p-4">
                <Heading
                    title="Soporte"
                    description="Los pedidos de las administradoras. Respondé desde el pedido: les llega por correo."
                />

                {!inbox && (
                    <p className="rounded-lg border border-dashed p-3 text-sm text-muted-foreground">
                        No hay buzón de soporte configurado (SUPPORT_EMAIL): los
                        pedidos nuevos no llegan por correo, solo se ven acá.
                    </p>
                )}

                <div className="flex flex-wrap gap-2">
                    <Button
                        asChild
                        size="sm"
                        variant={status === null ? 'default' : 'outline'}
                    >
                        <Link href={index()}>Pendientes ({pending})</Link>
                    </Button>
                    {statuses.map((choice) => (
                        <Button
                            key={choice.value}
                            asChild
                            size="sm"
                            variant={
                                status === choice.value ? 'default' : 'outline'
                            }
                        >
                            <Link
                                href={index({
                                    query: { estado: choice.value },
                                })}
                            >
                                {choice.label} ({counts[choice.value] ?? 0})
                            </Link>
                        </Button>
                    ))}
                </div>

                {tickets.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No hay pedidos acá.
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
                                                ticket.organization,
                                                ticket.condominium,
                                                ticket.kind_label,
                                                ticket.opened_by,
                                                formatDateTime(
                                                    ticket.last_message_at,
                                                ),
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                        {ticket.waiting && (
                                            <span className="block font-medium text-destructive">
                                                Espera respuesta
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

PlatformSupportIndex.layout = {
    breadcrumbs: [{ title: 'Soporte', href: index() }],
};
