<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Support\QrPaymentNotices;
use App\Modules\Payments\Actions\QueryIntents;
use App\Modules\Payments\Actions\ResolveIntent;
use App\Modules\Payments\Enums\Resolution;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * W2 (PAY-05): la plata de un pago marcado para devolver ya se devolvió.
 */
final class ConfirmQrRefund
{
    public function __construct(
        private readonly ResolveIntent $resolve,
        private readonly QueryIntents $intents,
        private readonly DescribeActiveCondominium $condominium,
        private readonly QrPaymentNotices $notices,
    ) {}

    public function handle(int $intentId, CarbonImmutable $refundedOn, ?string $reference, int $userId): PaymentIntent
    {
        $timezone = $this->condominium->handle()['timezone'];
        $paidOn = $this->intents->handle(StartQrPayment::PURPOSE)->findOrFail($intentId)->paid_at?->setTimezone($timezone)->toDateString();

        if ($refundedOn->toDateString() > CarbonImmutable::now($timezone)->toDateString()) {
            throw ValidationException::withMessages(['refunded_on' => __('La fecha de la devolución no puede ser futura.')]);
        }

        if ($paidOn !== null && $refundedOn->toDateString() < $paidOn) {
            throw ValidationException::withMessages(['refunded_on' => __('No puede ser anterior al pago.')]);
        }

        $intent = $this->resolve->handle($intentId, Resolution::Refunded, $userId, ['refunded_on' => $refundedOn, 'refund_reference' => $reference]);
        $this->notices->resolved($intent);

        return $intent;
    }
}
