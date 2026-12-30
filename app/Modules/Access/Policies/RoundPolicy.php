<?php

declare(strict_types=1);

namespace App\Modules\Access\Policies;

use App\Models\User;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * RD1 (ACC-17): portería (access.register) hace las rondas; la administración y el directorio
 * (access.view) ven cómo quedaron; la administración (access.manage) arma puntos y horarios.
 */
final class RoundPolicy extends TenantPolicy
{
    public function scan(User $user): bool
    {
        return $this->allows($user, Permission::AccessRegister);
    }

    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::AccessView);
    }

    public function manage(User $user): bool
    {
        return $this->allows($user, Permission::AccessManage);
    }
}
