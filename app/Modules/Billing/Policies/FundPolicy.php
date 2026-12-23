<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Billing\Models\Fund;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * FO1: los fondos y sus movimientos se ven con billing.view (administración, directorio, contador);
 * se crean, se cambian y se mueve plata con el saldo libre con billing.manage.
 */
final class FundPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::BillingView);
    }

    public function view(User $user, Fund $fund): bool
    {
        return $this->allows($user, Permission::BillingView, $fund);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::BillingManage);
    }

    public function update(User $user, Fund $fund): bool
    {
        return $this->allows($user, Permission::BillingManage, $fund);
    }
}
