<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Billing\Models\Expense;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * EG1: los egresos se ven con billing.view (administración, directorio, contador) y se registran y
 * anulan con billing.manage (administración, contador). Uno anulado no se vuelve a anular.
 */
final class ExpensePolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::BillingView);
    }

    public function view(User $user, Expense $expense): bool
    {
        return $this->allows($user, Permission::BillingView, $expense);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::BillingManage);
    }

    /** EG2: carga de egresos por plantilla. */
    public function import(User $user): bool
    {
        return $this->allows($user, Permission::BillingManage);
    }

    public function void(User $user, Expense $expense): bool
    {
        return ! $expense->isVoid() && $this->allows($user, Permission::BillingManage, $expense);
    }
}
