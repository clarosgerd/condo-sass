<?php

declare(strict_types=1);

namespace App\Modules\Access\Policies;

use App\Models\User;
use App\Modules\Access\Models\RestrictedPerson;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * L1: la administración (access.manage) lleva la lista de restringidos. Portería la recibe para
 * avisar al registrar, pero no la cambia.
 */
final class RestrictedPersonPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::AccessManage);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::AccessManage);
    }

    public function update(User $user, RestrictedPerson $person): bool
    {
        return $this->allows($user, Permission::AccessManage, $person);
    }
}
