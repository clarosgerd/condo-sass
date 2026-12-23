<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Billing\Models\FundTransfer;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * FO1 (FON-04): un movimiento con el saldo libre se ve como los fondos y se anula con billing.manage.
 */
final class FundTransferPolicy extends TenantPolicy
{
    public function view(User $user, FundTransfer $transfer): bool
    {
        return $this->allows($user, Permission::BillingView, $transfer);
    }

    public function void(User $user, FundTransfer $transfer): bool
    {
        return $transfer->voided_at === null && $this->allows($user, Permission::BillingManage, $transfer);
    }
}
