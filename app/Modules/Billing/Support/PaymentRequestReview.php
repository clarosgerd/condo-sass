<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\PaymentRequestStatus;
use App\Modules\Billing\Models\PaymentRequest;
use App\Modules\Billing\Notifications\PaymentRequestReviewed;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Shared\Money\Money;
use Illuminate\Validation\ValidationException;

/**
 * @internal G3: lo común de aprobar y rechazar una solicitud de pago: bloquearla mientras se revisa
 * (dos personas no la revisan dos veces) y avisarle a quien la mandó.
 */
final class PaymentRequestReview
{
    public function __construct(
        private readonly DescribeUnits $units,
        private readonly DescribeActiveCondominium $condominium,
    ) {}

    /** Dentro de una transacción: la solicitud bloqueada, si sigue pendiente. */
    public function lockPending(PaymentRequest $request): PaymentRequest
    {
        $locked = PaymentRequest::query()->lockForUpdate()->findOrFail($request->id);

        if (! $locked->isPending()) {
            throw ValidationException::withMessages(['request' => __('La solicitud ya fue revisada.')]);
        }

        return $locked;
    }

    /** Después de la transacción: el correo con el recibo o con el motivo. */
    public function notify(PaymentRequest $request): void
    {
        $request->loadMissing(['submitter', 'payment']);

        if ($request->submitter === null) {
            return;
        }

        $place = $this->condominium->handle();

        $request->submitter->notify(new PaymentRequestReviewed(
            condominium: $place['name'],
            unit: $this->units->handle([$request->unit_id])[$request->unit_id]['code'] ?? '—',
            amount: Money::format($request->amount, $place['currency']),
            paidOn: $request->paid_on->format('d/m/Y'),
            approved: $request->status === PaymentRequestStatus::Approved,
            reason: $request->rejection_reason,
            receiptNumber: $request->payment?->receiptLabel(),
            url: route('condominium.billing.my-payments.index'),
        ));
    }
}
