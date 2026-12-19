<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Policies;

use App\Models\User;
use App\Modules\Tenancy\Models\Organization;

/**
 * Las administradoras las gestiona solo el superadmin de la plataforma (TEN-01, PLT-06).
 */
final class OrganizationPolicy
{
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
