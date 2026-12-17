<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Billing\Models\ChargeBatch;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * F2: los cargos generados se ven con billing.view (administración, directorio, contador) y se
 * generan con billing.manage (administración y contador).
 */
final class ChargeBatchPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::BillingView);
    }

    public function view(User $user, ChargeBatch $batch): bool
    {
        return $this->allows($user, Permission::BillingView, $batch);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::BillingManage);
    }
}
