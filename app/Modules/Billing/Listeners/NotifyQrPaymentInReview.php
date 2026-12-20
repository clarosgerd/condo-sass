<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listeners;

use App\Modules\Billing\Actions\StartQrPayment;
use App\Modules\Billing\Support\QrPaymentNotices;
use App\Modules\Payments\Events\PaymentNeedsReview;

/**
 * W2: avisa a quienes cobran que un pago de expensas por QR espera una decisión.
 */
final class NotifyQrPaymentInReview
{
    public function __construct(private readonly QrPaymentNotices $notices) {}

    public function handle(PaymentNeedsReview $event): void
    {
        if ($event->purpose === StartQrPayment::PURPOSE) {
            $this->notices->inReview($event);
        }
    }
}
