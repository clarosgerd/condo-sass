<?php

declare(strict_types=1);

namespace App\Modules\Access\Policies;

use App\Models\User;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * K1: la administración (access.manage) configura los puntos de acceso. El guardia los usa al
 * registrar, pero no los cambia.
 */
final class AccessPointPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::AccessManage);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::AccessManage);
    }

    public function update(User $user, AccessPoint $point): bool
    {
        return $this->allows($user, Permission::AccessManage, $point);
    }
}
