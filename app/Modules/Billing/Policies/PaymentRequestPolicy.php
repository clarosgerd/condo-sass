<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Billing\Models\PaymentRequest;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;
use App\Shared\Tenancy\TenantContext;

/**
 * G3: dos lados.
 *
 * - La administración las ve con billing.view y las aprueba o rechaza con billing.manage, solo
 *   mientras están pendientes.
 * - Un residente vigente de una unidad que recibe cargos puede mandar solicitudes, y ve las suyas.
 */
final class PaymentRequestPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::BillingView);
    }

    public function view(User $user, PaymentRequest $request): bool
    {
        return $this->allows($user, Permission::BillingView, $request);
    }

    public function review(User $user, PaymentRequest $request): bool
    {
        return $request->isPending() && $this->allows($user, Permission::BillingManage, $request);
    }

    /** El residente: tiene al menos una unidad suya que recibe cargos. */
    public function submit(User $user): bool
    {
        return app(TenantContext::class)->has() && app(ListResidentUnits::class)->handle($user->id) !== [];
    }

    /** El residente ve las solicitudes que mandó él, del condominio activo. */
    public function viewOwn(User $user, PaymentRequest $request): bool
    {
        return $request->submitted_by === $user->id
            && app(TenantContext::class)->has()
            && $request->condominium_id === app(TenantContext::class)->idOrFail();
    }
}
