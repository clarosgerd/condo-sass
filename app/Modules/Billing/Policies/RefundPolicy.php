<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * G4: los reintegros se ven con billing.view y se registran con billing.manage.
 */
final class RefundPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::BillingView);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::BillingManage);
    }
}
