<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Listeners;

use App\Modules\Payments\Events\PaymentNeedsReview;
use App\Modules\Tenancy\Actions\StartSubscriptionPayment;
use App\Modules\Tenancy\Support\SubscriptionNotices;

/**
 * X2: avisa al superadmin que el pago de un plan espera una decisión.
 */
final class NotifySubscriptionPaymentInReview
{
    public function __construct(private readonly SubscriptionNotices $notices) {}

    public function handle(PaymentNeedsReview $event): void
    {
        if ($event->purpose === StartSubscriptionPayment::PURPOSE) {
            $this->notices->inReview($event);
        }
    }
}
