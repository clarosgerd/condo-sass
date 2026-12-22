<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Policies;

use App\Models\User;
use App\Modules\Tasks\Models\Location;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * R1: las categorías y las ubicaciones las configura la administración.
 */
final class CatalogPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::TasksManage);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::TasksManage);
    }

    public function update(User $user, TaskCategory|Location $item): bool
    {
        return $this->allows($user, Permission::TasksManage, $item);
    }
}
