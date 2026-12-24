<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Policies;

use App\Models\User;
use App\Modules\Tasks\Models\RecurringTask;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * RC1 (TAR-12): las tareas recurrentes las ven quienes ven todas las tareas (administración y
 * directorio) y las maneja la administración.
 */
final class RecurringTaskPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::TasksView);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::TasksManage);
    }

    public function update(User $user, RecurringTask $recurring): bool
    {
        return $this->allows($user, Permission::TasksManage, $recurring);
    }
}
