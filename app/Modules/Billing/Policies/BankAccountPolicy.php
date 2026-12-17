<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * G3: la cuenta bancaria del condominio la carga quien maneja la cobranza.
 */
final class BankAccountPolicy extends TenantPolicy
{
    public function update(User $user): bool
    {
        return $this->allows($user, Permission::BillingManage);
    }
}
