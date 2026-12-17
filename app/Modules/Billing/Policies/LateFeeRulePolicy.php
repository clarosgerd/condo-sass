<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * H2: las reglas de mora las configura quien maneja la cobranza.
 */
final class LateFeeRulePolicy extends TenantPolicy
{
    public function update(User $user): bool
    {
        return $this->allows($user, Permission::BillingManage);
    }
}
