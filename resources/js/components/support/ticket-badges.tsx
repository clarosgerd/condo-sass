import { Badge } from '@/components/ui/badge';
import type { SupportTicketSummary } from '@/types';

/** SP1 (PLT-08): estado y prioridad de un pedido. */
export function TicketBadges({ ticket }: { ticket: SupportTicketSummary }) {
    return (
        <div className="flex flex-wrap items-center gap-1.5">
            <Badge
                variant={
                    ticket.status === 'resolved'
                        ? 'secondary'
                        : ticket.status === 'open'
                          ? 'default'
                          : 'outline'
                }
            >
                {ticket.status_label}
            </Badge>
            {ticket.priority === 'high' && (
                <Badge variant="destructive">Prioridad alta</Badge>
            )}
        </div>
    );
}
