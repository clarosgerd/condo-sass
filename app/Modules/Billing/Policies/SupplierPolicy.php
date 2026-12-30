<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Billing\Models\Supplier;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * EG1 (ACC-21): el directorio de proveedores se ve con billing.view y se mantiene con
 * billing.manage. Uno con egresos no se borra: se desactiva. SD1: los recomendados se ven con
 * suppliers.directory.
 */
final class SupplierPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::BillingView);
    }

    /** SD1 (ACC-21): la lista de recomendados (residentes; la administración también la ve). */
    public function viewDirectory(User $user): bool
    {
        return $this->allows($user, Permission::SuppliersDirectory);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::BillingManage);
    }

    public function update(User $user, Supplier $supplier): bool
    {
        return $this->allows($user, Permission::BillingManage, $supplier);
    }

    public function delete(User $user, Supplier $supplier): bool
    {
        return $this->allows($user, Permission::BillingManage, $supplier) && ! $supplier->expenses()->exists();
    }
}
