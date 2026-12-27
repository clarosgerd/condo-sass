<?php

declare(strict_types=1);

namespace App\Modules\Access\Policies;

use App\Models\User;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * FV1: los ajustes de portería (el plazo de las fotos) los cambia la administración (access.manage).
 */
final class AccessSettingsPolicy extends TenantPolicy
{
    public function update(User $user): bool
    {
        return $this->allows($user, Permission::AccessManage);
    }
}
