<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Billing\Models\Account;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * E1: ver el catálogo (administración, directorio, contador) y gestionarlo (administración y
 * contador). Las cuentas de sistema no se borran.
 */
final class AccountPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::BillingView);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::BillingManage);
    }

    /** E2: carga por plantilla; crea y cambia cuentas. */
    public function import(User $user): bool
    {
        return $this->allows($user, Permission::BillingManage);
    }

    public function update(User $user, Account $account): bool
    {
        return $this->allows($user, Permission::BillingManage, $account);
    }

    public function delete(User $user, Account $account): bool
    {
        return ! $account->is_system && $this->allows($user, Permission::BillingManage, $account);
    }
}
