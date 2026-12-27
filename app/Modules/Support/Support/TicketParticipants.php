<?php

declare(strict_types=1);

namespace App\Modules\Support\Support;

use App\Models\User;
use App\Modules\Support\Models\SupportMessage;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Tenancy\Actions\ListAdministeredOrganizations;
use Illuminate\Support\Collection;

/**
 * @internal SP1 (PLT-08): a quién de la administradora se le avisa de una respuesta: quien abrió el pedido
 * y quienes escribieron en él, si todavía hablan por esa administradora. Nunca quien hizo el cambio.
 */
final class TicketParticipants
{
    public function __construct(private readonly ListAdministeredOrganizations $organizations) {}

    /**
     * @return Collection<int, User>
     */
    public function handle(SupportTicket $ticket, ?int $except = null): Collection
    {
        $ids = SupportMessage::query()->where('ticket_id', $ticket->id)->where('from_platform', false)
            ->whereNotNull('user_id')->pluck('user_id')
            ->push($ticket->opened_by)->filter()->unique()
            ->reject(fn (int $id): bool => $id === $except);

        return User::query()->whereIn('id', $ids->all())->orderBy('id')->get()
            ->filter(fn (User $user): bool => $this->organizations->includes($user, $ticket->organization_id))
            ->values();
    }
}
