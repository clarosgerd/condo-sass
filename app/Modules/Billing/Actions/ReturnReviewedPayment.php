<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Support\QrPaymentNotices;
use App\Modules\Payments\Actions\ResolveIntent;
use App\Modules\Payments\Enums\Resolution;
use App\Modules\Payments\Models\PaymentIntent;

/**
 * W2 (PAY-05): marca un pago en revisión para devolver. La devolución se hace fuera del sistema y se
 * confirma con ConfirmQrRefund. No pasa por el libro: ese dinero nunca fue un abono de la unidad.
 */
final class ReturnReviewedPayment
{
    public function __construct(private readonly ResolveIntent $resolve, private readonly QrPaymentNotices $notices) {}

    public function handle(int $intentId, string $reason, int $userId): PaymentIntent
    {
        $intent = $this->resolve->handle($intentId, Resolution::Refund, $userId, ['note' => $reason]);
        $this->notices->resolved($intent);

        return $intent;
    }
}
