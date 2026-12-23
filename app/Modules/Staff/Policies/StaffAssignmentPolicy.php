<?php

declare(strict_types=1);

namespace App\Modules\Staff\Policies;

use App\Models\User;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * PE1: dentro del condominio, la administración ve el personal que la administradora le asignó. Las
 * fichas y las asignaciones las maneja quien responde por la administradora (OrganizationPolicy).
 */
final class StaffAssignmentPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::StaffView);
    }

    /** PE2: cargar ausencias y reemplazos del personal del condominio. */
    public function manage(User $user): bool
    {
        return $this->allows($user, Permission::StaffManage);
    }
}
