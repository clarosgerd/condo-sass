<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Billing\Models\Payment;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * G1: los abonos y sus comprobantes se ven con billing.view; se registran con billing.manage.
 */
final class PaymentPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::BillingView);
    }

    public function view(User $user, Payment $payment): bool
    {
        return $this->allows($user, Permission::BillingView, $payment);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::BillingManage);
    }
}
