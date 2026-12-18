<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Resources;

use App\Modules\Billing\Models\PaymentRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * I1: una solicitud de pago que mandó el residente, con su estado.
 *
 * @mixin PaymentRequest
 */
final class PaymentRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'unit_id' => $this->unit_id,
            'method' => $this->method->value,
            'method_label' => $this->method->label(),
            'amount' => Amount::of($this->amount),
            'paid_on' => $this->paid_on->toDateString(),
            'reference' => $this->reference,
            'notes' => $this->notes,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'rejection_reason' => $this->rejection_reason,
            'created_at' => $this->created_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            // Al aprobarla se crea el abono: su recibo se baja por payments/{id}/receipt.
            'payment_id' => $this->payment_id,
            'receipt_number' => $this->payment?->receiptLabel(),
        ];
    }
}
