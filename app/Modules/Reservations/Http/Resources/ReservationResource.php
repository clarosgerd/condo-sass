<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Http\Resources;

use App\Modules\Reservations\Models\Reservation;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * RS5: una reserva de las viviendas del residente. `date`, `start` y `end` van en la hora del
 * condominio ("00:00" de fin es la medianoche); `starts_at` y `ends_at`, como instante.
 *
 * @mixin Reservation
 */
final class ReservationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $timezone = app(DescribeActiveCondominium::class)->handle()['timezone'];
        $start = $this->starts_at->toImmutable()->setTimezone($timezone);
        $end = $this->ends_at->toImmutable()->setTimezone($timezone);

        return [
            'id' => $this->id,
            'amenity' => ['id' => $this->amenity_id, 'name' => $this->amenity->name],
            'unit_id' => $this->unit_id,
            'date' => $start->toDateString(),
            'start' => $start->format('H:i'),
            'end' => $end->format('H:i'),
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'status' => ['value' => $this->status->value, 'label' => $this->status->label()],
            'note' => $this->note,
            'decision_note' => $this->decision_note,
            /** Montos en centavos, los del área cuando se pidió. */
            'price' => $this->price,
            'booking_amount' => $this->booking_amount,
            'deposit' => $this->deposit,
            /** Lo que falta pagar para confirmarla cuando está `awaiting_payment`, en centavos. */
            'amount_to_confirm' => $this->amountToConfirm(),
            'can_cancel' => $this->status->holds() && $this->ends_at->isFuture() && Gate::allows('cancelOwn', $this->resource),
        ];
    }
}
