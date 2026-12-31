<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Billing\Models\UtilityProvider;

/**
 * SC2 (doc 23): el catálogo de empresas de servicios es de la plataforma: lo mantiene solo el
 * superadmin. Una empresa con medidores o facturas no se borra: se desactiva.
 */
final class UtilityProviderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_superadmin;
    }

    public function create(User $user): bool
    {
        return $user->is_superadmin;
    }

    public function update(User $user, UtilityProvider $provider): bool
    {
        return $user->is_superadmin;
    }

    public function delete(User $user, UtilityProvider $provider): bool
    {
        return $user->is_superadmin && ! $provider->inUse();
    }
}
