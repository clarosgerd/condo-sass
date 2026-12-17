<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * H1: los ajustes de cobranza (tolerancia de mora) los cambia quien maneja la cobranza.
 */
final class BillingSettingsPolicy extends TenantPolicy
{
    public function update(User $user): bool
    {
        return $this->allows($user, Permission::BillingManage);
    }
}
