<?php

declare(strict_types=1);

namespace App\Modules\Payments\Policies;

use App\Models\User;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * Y2: la cuenta de cobro por QR del condominio la maneja quien administra la cobranza; la de la
 * plataforma, el superadmin.
 */
final class PaymentAccountPolicy extends TenantPolicy
{
    public function manage(User $user): bool
    {
        return $this->allows($user, Permission::BillingManage);
    }

    public function managePlatform(User $user): bool
    {
        return $user->is_superadmin;
    }
}
