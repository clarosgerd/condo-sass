<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Billing\Models\TreasuryTransfer;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * CJ1 (CAJ-03): un traspaso se ve como las cajas y se anula con billing.manage.
 */
final class TreasuryTransferPolicy extends TenantPolicy
{
    public function view(User $user, TreasuryTransfer $transfer): bool
    {
        return $this->allows($user, Permission::BillingView, $transfer);
    }

    public function void(User $user, TreasuryTransfer $transfer): bool
    {
        return $transfer->voided_at === null && $this->allows($user, Permission::BillingManage, $transfer);
    }
}
