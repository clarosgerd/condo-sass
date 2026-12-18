<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Resources;

use App\Modules\Billing\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * I1: un abono registrado a una unidad del residente. Lo asignado, lo reintegrado y lo que queda a
 * favor vienen de withSum (ResidentPortal::payments).
 *
 * @mixin Payment
 */
final class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $allocated = (int) $this->getAttribute('allocations_sum_amount');
        $refunded = (int) $this->getAttribute('refunds_sum_amount');

        return [
            'id' => $this->id,
            'unit_id' => $this->unit_id,
            'receipt_number' => $this->receiptLabel(),
            'paid_on' => $this->paid_on->toDateString(),
            'method' => $this->method->value,
            'method_label' => $this->method->label(),
            'reference' => $this->reference,
            'amount' => Amount::of($this->amount),
            'allocated' => Amount::of($allocated),
            'refunded' => Amount::of($refunded),
            'unallocated' => Amount::of($this->amount - $allocated - $refunded),
        ];
    }
}
