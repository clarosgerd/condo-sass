<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Billing\Enums\BudgetStatus;
use App\Modules\Billing\Models\Budget;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * PR1: el presupuesto lo ven quienes ven la cobranza; lo carga, lo manda y lo reformula quien la
 * gestiona; lo aprueba o lo observa el directorio (billing.approve, que la administración no tiene).
 */
final class BudgetPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::BillingView);
    }

    /** Cargar, mandar, reformular y descartar (sin presupuesto todavía: por año). */
    public function create(User $user): bool
    {
        return $this->allows($user, Permission::BillingManage);
    }

    public function review(User $user, Budget $budget): bool
    {
        return $budget->status === BudgetStatus::Submitted && $this->allows($user, Permission::BillingApprove, $budget);
    }

    /** PR2 (PRE-05): el directorio publica el aprobado para los residentes, una vez por versión. */
    public function publish(User $user, Budget $budget): bool
    {
        return $budget->status === BudgetStatus::Approved && $budget->published_at === null && $this->allows($user, Permission::BillingApprove, $budget);
    }
}
