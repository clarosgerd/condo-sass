<?php

declare(strict_types=1);

namespace App\Modules\Payments\Policies;

use App\Models\User;
use App\Modules\Payments\Enums\ProviderKey;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Support\Providers;
use App\Shared\Tenancy\TenantContext;

/**
 * W1: cada uno ve y cancela solo los cobros que generó, en el condominio activo.
 */
final class PaymentIntentPolicy
{
    public function viewOwn(User $user, PaymentIntent $intent): bool
    {
        return $intent->created_by === $user->id
            && $intent->condominium_id !== null
            && $intent->condominium_id === app(TenantContext::class)->id();
    }

    /** V2: solo un cobro simulado propio, y nunca en producción. */
    public function simulate(User $user, PaymentIntent $intent): bool
    {
        return $this->viewOwn($user, $intent)
            && $intent->account->provider === ProviderKey::Simulated
            && app(Providers::class)->allows(ProviderKey::Simulated);
    }
}
