<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Billing\Models\BankStatement;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * CO1, CO2: los extractos del banco se ven como las cajas (billing.view) y se importan, cruzan y
 * borran con billing.manage.
 */
final class BankStatementPolicy extends TenantPolicy
{
    public function view(User $user, BankStatement $statement): bool
    {
        return $this->allows($user, Permission::BillingView, $statement);
    }

    /** CO2: cruzar sus líneas y buscar coincidencias. */
    public function update(User $user, BankStatement $statement): bool
    {
        return $this->allows($user, Permission::BillingManage, $statement);
    }

    public function delete(User $user, BankStatement $statement): bool
    {
        return $this->allows($user, Permission::BillingManage, $statement);
    }
}
