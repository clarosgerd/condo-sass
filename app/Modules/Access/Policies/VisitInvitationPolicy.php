<?php

declare(strict_types=1);

namespace App\Modules\Access\Policies;

use App\Models\User;
use App\Modules\Access\Models\VisitInvitation;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;
use App\Shared\Tenancy\TenantContext;

/**
 * N1 (ACC-09): invita quien es residente vigente en el condominio activo. Cada uno ve y anula solo
 * las suyas: quien vive en la misma unidad, o su propietario, no ve a quién invitó el otro.
 *
 * O3: la administración (access.manage) ve las vigentes de todos e invita para cualquier unidad. Abre
 * y anula las que hizo la administración, no las de los residentes.
 */
final class VisitInvitationPolicy extends TenantPolicy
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
            && ! $invitation->by_administration
            && $invitation->host_id === $user->id;
    }

    public function revoke(User $user, VisitInvitation $invitation): bool
    {
        return $this->view($user, $invitation);
    }

    public function manageAny(User $user): bool
    {
        return $this->allows($user, Permission::AccessManage);
    }

    public function manage(User $user, VisitInvitation $invitation): bool
    {
        return $invitation->by_administration && $this->allows($user, Permission::AccessManage, $invitation);
    }
}
