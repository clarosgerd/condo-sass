<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Policies;

use App\Models\User;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\OrganizationManager;

/**
 * Las administradoras las gestiona solo el superadmin de la plataforma (TEN-01, PLT-06). X1: quien
 * responde por una ve y paga su plan.
 */
final class OrganizationPolicy
{
    /** X1: tiene alguna administradora a cargo. */
    public function manageAny(User $user): bool
    {
        return OrganizationManager::query()->where('user_id', $user->id)->exists();
    }

    /** X1: ver y pagar el plan de esta administradora. El superadmin usa Facturación. */
    public function manage(User $user, Organization $organization): bool
    {
        return $organization->managers()->where('user_id', $user->id)->exists();
    }

    /** X5: con el alta, quien responde por ella crea sus condominios. */
    public function createCondominium(User $user, Organization $organization): bool
    {
        return $organization->isActive() && $this->manage($user, $organization);
    }

    public function viewAny(User $user): bool
    {
        return $user->is_superadmin;
    }

    public function view(User $user, Organization $organization): bool
    {
        return $user->is_superadmin;
    }

    public function create(User $user): bool
    {
        return $user->is_superadmin;
    }

    /** Editar, suspender y reactivar. */
    public function update(User $user, Organization $organization): bool
    {
        return $user->is_superadmin;
    }

    /** J4: la facturación de la plataforma a las administradoras (cobros y pagos). */
    public function bill(User $user): bool
    {
        return $user->is_superadmin;
    }
}
