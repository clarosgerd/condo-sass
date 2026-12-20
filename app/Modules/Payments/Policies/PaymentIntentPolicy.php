<?php

declare(strict_types=1);

namespace App\Modules\Payments\Policies;

use App\Models\User;
use App\Modules\Payments\Enums\ProviderKey;
use App\Modules\Payments\Enums\Resolution;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Support\Providers;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;
use App\Shared\Tenancy\TenantContext;

/**
 * W1: cada uno ve y cancela solo los cobros que generó, en el condominio activo. W2: la administración los
 * ve con billing.view y resuelve los que están en revisión con billing.manage.
 */
final class PaymentIntentPolicy extends TenantPolicy
{
    /** W2: la administración ve los del condominio. */
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::BillingView);
    }

    public function view(User $user, PaymentIntent $intent): bool
    {
        return $this->allows($user, Permission::BillingView, $intent);
    }

    /** Aplicarlo o marcarlo para devolver, y después confirmar la devolución. */
    public function resolve(User $user, PaymentIntent $intent): bool
    {
        return ($intent->needsReview() || $intent->resolution === Resolution::Refund)
            && $this->allows($user, Permission::BillingManage, $intent);
    }

    /** X2: los de la plataforma (el plan) no dependen del condominio activo. */
    public function viewOwn(User $user, PaymentIntent $intent): bool
    {
        return $intent->created_by === $user->id
            && ($intent->is_platform || ($intent->condominium_id !== null && $intent->condominium_id === app(TenantContext::class)->id()));
    }

    /** V2: solo un cobro simulado propio, y nunca en producción. */
    public function simulate(User $user, PaymentIntent $intent): bool
    {
        return $this->viewOwn($user, $intent)
            && $intent->account->provider === ProviderKey::Simulated
            && app(Providers::class)->allows(ProviderKey::Simulated);
    }
}
