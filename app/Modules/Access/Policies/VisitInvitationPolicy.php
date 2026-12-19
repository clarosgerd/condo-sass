<?php

declare(strict_types=1);

namespace App\Modules\Access\Policies;

use App\Models\User;
use App\Modules\Access\Models\VisitInvitation;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use App\Shared\Tenancy\TenantContext;

/**
 * N1 (ACC-09): invita quien es residente vigente en el condominio activo. Cada uno ve y anula solo
 * las suyas: quien vive en la misma unidad, o su propietario, no ve a quién invitó el otro.
 */
final class VisitInvitationPolicy
{
    public function viewAny(User $user): bool
    {
        return app(TenantContext::class)->has() && app(ListResidentUnits::class)->handle($user->id) !== [];
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, VisitInvitation $invitation): bool
    {
        return $this->viewAny($user)
            && $invitation->condominium_id === app(TenantContext::class)->id()
            && $invitation->host_id === $user->id;
    }

    public function revoke(User $user, VisitInvitation $invitation): bool
    {
        return $this->view($user, $invitation);
    }
}
