<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use App\Models\User;
use App\Modules\Access\Models\AuthorizedVisitor;
use App\Modules\Access\Models\Visit;
use App\Modules\Access\Models\VisitInvitation;
use App\Modules\Access\Notifications\VisitEntered;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListMembersWithPermission;
use App\Modules\Tenancy\Actions\ListUnitOccupants;
use App\Modules\Tenancy\Authorization\Permission;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Q1 (ACC-12): avisa que entró una visita. Se llama después de registrarla, y solo si es nueva.
 *
 * - Con invitación, a quien invitó; si es un grupo, solo cuando entra la primera persona.
 * - Una visita frecuente que cargó un residente, a ese residente: los demás de la unidad no la ven.
 * - Las demás, a quienes viven en la unidad (ListUnitOccupants). Sin unidad no se avisa.
 */
final class VisitNotices
{
    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly DescribeUnits $units,
        private readonly ListUnitOccupants $occupants,
        private readonly ListMembersWithPermission $members,
    ) {}

    public function entered(Visit $visit): void
    {
        $invitation = $visit->visit_invitation_id === null ? null : VisitInvitation::query()->find($visit->visit_invitation_id);

        if ($invitation !== null && $invitation->max_uses > 1 && $invitation->uses > 1) {
            return;
        }

        $recipients = $this->recipients($visit, $invitation);

        if ($recipients->isEmpty()) {
            return;
        }

        $place = $this->condominium->handle();

        Notification::send($recipients, new VisitEntered(
            condominium: $place['name'],
            // Nunca el CI: si el guardia no anotó el nombre, el aviso va sin nombre.
            name: $invitation !== null && $invitation->max_uses > 1 ? $invitation->name : $visit->name,
            unit: $visit->unit_id === null ? null : ($this->units->handle([$visit->unit_id])[$visit->unit_id]['code'] ?? null),
            enteredAt: $visit->entered_at->copy()->setTimezone($place['timezone'])->format('d/m/Y H:i'),
            group: $invitation !== null && $invitation->max_uses > 1,
            offSchedule: $visit->off_schedule,
            url: $invitation?->by_administration
                ? route('condominium.access.guests.show', $invitation)
                : route('condominium.access.invitations.index'),
        ));
    }

    /**
     * @return Collection<int, User>
     */
    private function recipients(Visit $visit, ?VisitInvitation $invitation): Collection
    {
        if ($invitation !== null) {
            // Quien la cargó por la administración puede haber dejado el cargo: ahí no se le avisa.
            return $invitation->by_administration
                ? $this->members->handle(Permission::AccessManage)->whereKey($invitation->host_id)->get()->toBase()
                : collect([$invitation->host]);
        }

        $frequent = $visit->authorized_visitor_id === null ? null : AuthorizedVisitor::query()->find($visit->authorized_visitor_id);

        if ($frequent !== null && ! $frequent->by_administration) {
            return collect([$frequent->host]);
        }

        return $visit->unit_id === null ? collect() : $this->occupants->handle($visit->unit_id);
    }
}
