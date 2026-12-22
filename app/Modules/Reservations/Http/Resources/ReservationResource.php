<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Http\Resources;

use App\Modules\Reservations\Models\Reservation;
use App\Modules\Reservations\Support\ReservationCharges;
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
            'can_cancel' => $can = $this->status->holds() && $this->ends_at->isFuture() && Gate::allows('cancelOwn', $this->resource),
            /**
             * Si la puedo cancelar y tiene cargos: cuánto me devolverían (`refund`) y cuánto pierdo
             * (`kept`, la reserva pagada si cancelo con menos anticipación que la del área). En centavos.
             *
             * @var array{refund: int, kept: int, late: bool}|null
             */
            'cancel_preview' => $can && $this->booking_charge_id !== null ? app(ReservationCharges::class)->outcome($this->resource, false) : null,
            /** Ya cancelada: lo que quedó a favor para devolver y lo que se quedó el condominio, en centavos. */
            'refunded_amount' => $this->refunded_amount,
            'kept_amount' => $this->kept_amount,
            /**
             * RP4: los cargos de la reserva en la cuenta de la vivienda: `kind` es `booking` (lo que se
             * paga al reservar), `balance` (el saldo) o `deposit` (la garantía). Montos en centavos.
             */
            'charges' => ReservationCharges::summary($this->resource),
            /** RP4: después del uso, cómo se cerró la garantía: `returned`, `kept` o null si sigue abierta. */
            'deposit_outcome' => $this->deposit_outcome === null ? null : ['value' => $this->deposit_outcome->value, 'label' => $this->deposit_outcome->label()],
            'deposit_note' => $this->deposit_note,
        ];
    }
}
