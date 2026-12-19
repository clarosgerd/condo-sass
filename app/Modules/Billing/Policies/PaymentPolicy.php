<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Billing\Models\Payment;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;
use App\Shared\Tenancy\TenantContext;

/**
 * G1: los abonos y sus comprobantes se ven con billing.view; se registran con billing.manage.
 * I1: un residente vigente ve los abonos de sus unidades y baja su recibo.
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

    public function viewOwn(User $user, Payment $payment): bool
    {
        return app(TenantContext::class)->has()
            && $payment->condominium_id === app(TenantContext::class)->idOrFail()
            && app(ListResidentUnits::class)->includes($user->id, $payment->unit_id);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::BillingManage);
    }
}
