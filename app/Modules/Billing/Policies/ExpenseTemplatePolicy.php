<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Billing\Models\ExpenseTemplate;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * EG2: los gastos fijos se ven con billing.view y se mantienen y cargan con billing.manage, como
 * los egresos.
 */
final class ExpenseTemplatePolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::BillingView);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::BillingManage);
    }

    public function update(User $user, ExpenseTemplate $template): bool
    {
        return $this->allows($user, Permission::BillingManage, $template);
    }

    public function delete(User $user, ExpenseTemplate $template): bool
    {
        return $this->allows($user, Permission::BillingManage, $template);
    }
}
