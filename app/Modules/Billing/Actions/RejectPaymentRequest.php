<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\PaymentRequestStatus;
use App\Modules\Billing\Models\PaymentRequest;
use App\Modules\Billing\Support\PaymentRequestReview;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * G3 (BIL-08): rechazar una solicitud de pago pide un motivo, que el residente recibe por correo.
 */
final class RejectPaymentRequest
{
    public function __construct(private readonly PaymentRequestReview $review) {}

    public function handle(PaymentRequest $request, string $reason, ?int $reviewerId): PaymentRequest
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('Contá por qué se rechaza: el residente lo va a leer.')]);
        }

        $request = DB::transaction(function () use ($request, $reason, $reviewerId): PaymentRequest {
            $request = $this->review->lockPending($request);

            $request->forceFill([
                'status' => PaymentRequestStatus::Rejected,
                'reviewed_by' => $reviewerId,
                'reviewed_at' => CarbonImmutable::now(),
                'rejection_reason' => $reason,
            ])->save();

            return $request;
        });

        $this->review->notify($request);

        return $request;
    }
}
