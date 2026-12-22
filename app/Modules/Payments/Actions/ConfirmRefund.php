<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Enums\Resolution;
use App\Modules\Payments\Models\PaymentIntent;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * W2 (PAY-05): la plata de un pago marcado para devolver ya se devolvió. La fecha va en la zona de quien
 * cobró: ni futura ni anterior al pago.
 */
final class ConfirmRefund
{
    public function __construct(private readonly ResolveIntent $resolve) {}

    public function handle(int $intentId, CarbonImmutable $refundedOn, ?string $reference, int $userId, string $timezone, bool $platform = false): PaymentIntent
    {
        $intent = ($platform ? PaymentIntent::platform() : PaymentIntent::query())->findOrFail($intentId);
        $paidOn = $intent->paid_at?->setTimezone($timezone)->toDateString();

        if ($refundedOn->toDateString() > CarbonImmutable::now($timezone)->toDateString()) {
            throw ValidationException::withMessages(['refunded_on' => __('La fecha de la devolución no puede ser futura.')]);
        }

        if ($paidOn !== null && $refundedOn->toDateString() < $paidOn) {
            throw ValidationException::withMessages(['refunded_on' => __('No puede ser anterior al pago.')]);
        }

        return $this->resolve->handle($intentId, Resolution::Refunded, $userId, ['refunded_on' => $refundedOn, 'refund_reference' => $reference], platform: $platform);
    }
}
