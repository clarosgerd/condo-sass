<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Policies;

use App\Models\User;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Tenancy\TenantContext;

/**
 * Alta y listado de condominios: superadmin (C2). Los ajustes los edita también el administrador
 * del condominio, pero solo del condominio activo.
 */
final class CondominiumPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_superadmin;
    }

    public function create(User $user): bool
    {
        return $user->is_superadmin;
    }

    public function update(User $user, Condominium $condominium): bool
    {
        if ($user->is_superadmin) {
            return true;
        }

        return app(TenantContext::class)->id() === $condominium->id
            && $this->allows($user, Permission::CondominiumUpdate);
    }
}
