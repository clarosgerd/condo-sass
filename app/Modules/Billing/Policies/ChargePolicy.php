<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Models\Charge;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * F3: los cargos se ven con billing.view; los individuales se crean y los pendientes se anulan con
 * billing.manage.
 */
final class ChargePolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::BillingView);
    }

    public function view(User $user, Charge $charge): bool
    {
        return $this->allows($user, Permission::BillingView, $charge);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::BillingManage);
    }

    public function void(User $user, Charge $charge): bool
    {
        return $charge->status === ChargeStatus::Pending
            && $this->allows($user, Permission::BillingManage, $charge);
    }
}
