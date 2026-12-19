<?php

declare(strict_types=1);

namespace App\Modules\Access\Policies;

use App\Models\User;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * K2: portería (access.register) registra ingresos y ve los del día. M1: la bitácora completa
 * y su exportación (access.view).
 */
final class VisitPolicy extends TenantPolicy
{
    public function register(User $user): bool
    {
        return $this->allows($user, Permission::AccessRegister);
    }

    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::AccessView);
    }
}
