<?php

declare(strict_types=1);

namespace App\Modules\Support\Actions;

use App\Models\User;
use App\Modules\Support\Enums\TicketPriority;
use App\Modules\Support\Enums\TicketStatus;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Support\Notifications\SupportReplyNotice;
use App\Modules\Support\Support\TicketParticipants;
use Illuminate\Support\Facades\Notification;

/**
 * SP1 (PLT-08): el soporte cambia el estado o la prioridad. Al darlo por resuelto se avisa a la
 * administradora; si después escribe, se vuelve a abrir (ReplyToTicket).
 */
final class UpdateTicket
{
    public function __construct(private readonly TicketParticipants $participants) {}

    public function handle(SupportTicket $ticket, User $user, TicketStatus $status, TicketPriority $priority): SupportTicket
    {
        $resolvedNow = $status === TicketStatus::Resolved && $ticket->status !== TicketStatus::Resolved;

        $ticket->status = $status;
        $ticket->priority = $priority;
        $ticket->resolved_at = $status === TicketStatus::Resolved ? ($ticket->resolved_at ?? now()) : null;
        $ticket->resolved_by = $status === TicketStatus::Resolved ? ($ticket->resolved_by ?? $user->id) : null;
        $ticket->save();

        if ($resolvedNow) {
            Notification::send($this->participants->handle($ticket, except: $user->id), SupportReplyNotice::for($ticket, '', SupportReplyNotice::RESOLVED));
        }

        return $ticket;
    }
}
