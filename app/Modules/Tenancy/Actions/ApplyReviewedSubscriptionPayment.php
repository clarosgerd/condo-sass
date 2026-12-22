<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Payments\Actions\ResolveIntent;
use App\Modules\Payments\Enums\Resolution;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Tenancy\Enums\SubscriptionPaymentMethod;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Support\SubscriptionAccount;
use App\Modules\Tenancy\Support\SubscriptionNotices;

/**
 * X2: aplica un pago del plan que quedó en revisión, por lo que entró de verdad. Si sobra, queda a favor.
 */
final class ApplyReviewedSubscriptionPayment
{
    public function __construct(
        private readonly ResolveIntent $resolve,
        private readonly RegisterSubscriptionPayment $register,
        private readonly SubscriptionNotices $notices,
    ) {}

    public function handle(Organization $organization, int $intentId, int $userId): void
    {
        $intent = $this->resolve->handle($intentId, Resolution::Applied, $userId, within: fn (PaymentIntent $intent) => $this->register->handle($organization, [
            'amount' => (int) $intent->paid_amount,
            'paid_on' => ($intent->paid_at ?? now()->toImmutable())->setTimezone(SubscriptionAccount::TIMEZONE)->startOfDay(),
            'method' => SubscriptionPaymentMethod::Qr,
            'reference' => $intent->reference,
            'notes' => __('Pago por QR aplicado después de revisarlo. Motivo: :reason', ['reason' => (string) $intent->review_reason?->label()]),
            'payment_intent_id' => $intent->id,
        ], $userId), platform: true);

        $this->notices->resolved($organization, $intent);
    }
}
