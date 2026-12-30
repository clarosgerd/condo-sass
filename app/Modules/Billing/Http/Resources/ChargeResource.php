<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Resources;

use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Support\ResidentPortal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * I1: un cargo de una unidad del residente.
 *
 * @mixin Charge
 */
final class ChargeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'unit_id' => $this->unit_id,
            'account' => ['code' => $this->account->code, 'name' => $this->account->name],
            'concept' => $this->concept,
            'period' => $this->period->format('Y-m'),
            'amount' => Amount::of($this->amount),
            'paid' => Amount::of($this->paid_amount),
            'balance' => Amount::of($this->balance()),
            'due_date' => $this->due_date->toDateString(),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            // SP5: la lectura que generó el cargo (consumos y servicios), o null.
            'reading' => $this->whenLoaded('reading', fn () => $this->reading === null ? null : ResidentPortal::presentReading($this->reading->setRelation('account', $this->account))),
        ];
    }
}
