<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Policies;

use App\Models\User;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Membership;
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

    /** B4: cambiar al condominio, si tiene una membresía con la que puede entrar. */
    public function switchTo(User $user, Condominium $condominium): bool
    {
        return Membership::query()->usable()
            ->where('memberships.user_id', $user->id)
            ->where('memberships.condominium_id', $condominium->id)
            ->exists();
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
