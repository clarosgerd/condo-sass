<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Notifications\QrPaymentInReview;
use App\Modules\Billing\Notifications\QrPaymentResolved;
use App\Modules\Payments\Enums\Resolution;
use App\Modules\Payments\Events\PaymentNeedsReview;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListMembersWithPermission;
use App\Modules\Tenancy\Authorization\Permission;
use App\Shared\Money\Money;
use Illuminate\Support\Facades\Notification;

/**
 * @internal W2: los avisos de un pago por QR que no se registró solo. A quienes cobran, cuando entra; a
 * quien pagó, cuando se resuelve. Se llaman después de la transacción.
 */
final class QrPaymentNotices
{
    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly DescribeUnits $units,
        private readonly ListMembersWithPermission $members,
    ) {}

    public function inReview(PaymentNeedsReview $event): void
    {
        $recipients = $this->members->handle(Permission::BillingManage)->get();

        if ($recipients->isEmpty()) {
            return;
        }

        $place = $this->condominium->handle();
        Notification::send($recipients, new QrPaymentInReview(
            condominium: $place['name'],
            unit: $this->code((int) $event->subject['unit_id']),
            amount: Money::format($event->paidAmount, $place['currency']),
            reason: $event->reason,
            url: route('condominium.billing.qr-payments.show', $event->intentId),
        ));
    }

    public function resolved(PaymentIntent $intent): void
    {
        $intent->loadMissing('creator');

        if ($intent->creator === null || $intent->resolution === null) {
            return;
        }

        $place = $this->condominium->handle();
        $intent->creator->notify(new QrPaymentResolved(
            condominium: $place['name'],
            unit: $this->code((int) $intent->subject['unit_id']),
            amount: Money::format((int) $intent->paid_amount, $place['currency']),
            resolution: $intent->resolution,
            detail: match ($intent->resolution) {
                Resolution::Applied => Payment::query()->where('payment_intent_id', $intent->id)->first()?->receiptLabel(),
                Resolution::Refund => $intent->resolution_note,
                Resolution::Refunded => $intent->refund_reference,
            },
            url: route('condominium.payments.show', $intent->id),
        ));
    }

    private function code(int $unitId): string
    {
        return $this->units->handle([$unitId])[$unitId]['code'] ?? '—';
    }
}
