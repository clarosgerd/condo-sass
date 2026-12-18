<?php

declare(strict_types=1);

namespace App\Modules\Access\Policies;

use App\Models\User;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * K2: portería (access.register) registra ingresos y ve los del día. La bitácora completa
 * (access.view) llega en M1.
 */
final class VisitPolicy extends TenantPolicy
{
    public function register(User $user): bool
    {
        return $this->allows($user, Permission::AccessRegister);
    }
}
