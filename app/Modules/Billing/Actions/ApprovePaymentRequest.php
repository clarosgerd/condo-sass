<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\PaymentRequestStatus;
use App\Modules\Billing\Models\PaymentRequest;
use App\Modules\Billing\Support\PaymentRequestReview;
use App\Modules\Billing\Support\ReceiptFiles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * G3 (BIL-08): aprobar una solicitud de pago crea el abono (G1) con sus datos y una copia del
 * comprobante; el abono lleva su número de recibo (G2) y cubre los cargos más antiguos. Si el abono
 * no se puede crear, la solicitud sigue pendiente. El residente recibe el correo al terminar.
 */
final class ApprovePaymentRequest
{
    public function __construct(
        private readonly RegisterPayment $register,
        private readonly PaymentRequestReview $review,
    ) {}

    public function handle(PaymentRequest $request, ?int $reviewerId): PaymentRequest
    {
        $request = DB::transaction(function () use ($request, $reviewerId): PaymentRequest {
            $request = $this->review->lockPending($request);

            $payment = $this->register->handle([
                'unit_id' => $request->unit_id,
                'method' => $request->method,
                'amount' => $request->amount,
                'paid_on' => $request->paid_on,
                'reference' => $request->reference,
                'notes' => $request->notes,
                'receipt' => ReceiptFiles::file($request->receipt_path),
                'receipt_name' => $request->receipt_name,
            ], $reviewerId);

            try {
                $request->forceFill([
                    'status' => PaymentRequestStatus::Approved,
                    'reviewed_by' => $reviewerId,
                    'reviewed_at' => CarbonImmutable::now(),
                    'payment_id' => $payment->id,
                ])->save();
            } catch (Throwable $e) {
                // El abono se deshace con la transacción; su copia del comprobante, a mano.
                ReceiptFiles::delete($payment->receipt_path);

                throw $e;
            }

            return $request;
        });

        $this->review->notify($request);

        return $request;
    }
}
