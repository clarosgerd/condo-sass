<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Support\QrPaymentNotices;
use App\Modules\Payments\Actions\ResolveIntent;
use App\Modules\Payments\Enums\Resolution;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;

/**
 * W2 (PAY-05): aplica un pago en revisión a una unidad, por lo que entró de verdad. Cubre sus cargos
 * más antiguos y, si sobra, queda a favor, como cualquier abono.
 */
final class ApplyReviewedPayment
{
    public function __construct(
        private readonly ResolveIntent $resolve,
        private readonly RegisterPayment $register,
        private readonly DescribeActiveCondominium $condominium,
        private readonly QrPaymentNotices $notices,
    ) {}

    public function handle(int $intentId, int $unitId, int $userId): PaymentIntent
    {
        $intent = $this->resolve->handle($intentId, Resolution::Applied, $userId, within: fn (PaymentIntent $intent) => $this->register->handle([
            'unit_id' => $unitId,
            'method' => PaymentMethod::Qr,
            'amount' => (int) $intent->paid_amount,
            'paid_on' => ($intent->paid_at ?? now()->toImmutable())->setTimezone($this->condominium->handle()['timezone'])->startOfDay(),
            'reference' => $intent->reference,
            'notes' => __('Pago por QR aplicado después de revisarlo. Motivo: :reason', ['reason' => (string) $intent->review_reason?->label()]),
            'payment_intent_id' => $intent->id,
        ], $userId));

        $this->notices->resolved($intent);

        return $intent;
    }
}
