<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * CJ1: las cajas y sus movimientos se ven con billing.view (administración, directorio, contador);
 * se agregan, se cambian y se traspasa entre ellas con billing.manage.
 */
final class TreasuryPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::BillingView);
    }

    public function view(User $user, Treasury $treasury): bool
    {
        return $this->allows($user, Permission::BillingView, $treasury);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::BillingManage);
    }

    public function update(User $user, Treasury $treasury): bool
    {
        return $this->allows($user, Permission::BillingManage, $treasury);
    }
}
