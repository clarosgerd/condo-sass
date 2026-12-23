<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Billing\Models\BankStatement;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * CO1: los extractos del banco se ven como las cajas (billing.view) y se importan y borran con
 * billing.manage.
 */
final class BankStatementPolicy extends TenantPolicy
{
    public function view(User $user, BankStatement $statement): bool
    {
        return $this->allows($user, Permission::BillingView, $statement);
    }

    public function delete(User $user, BankStatement $statement): bool
    {
        return $this->allows($user, Permission::BillingManage, $statement);
    }
}
