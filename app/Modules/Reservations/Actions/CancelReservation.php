<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Actions;

use App\Modules\Reservations\Enums\ReservationStatus;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Reservations\Support\ReservationCharges;
use App\Modules\Reservations\Support\ReservationNotices;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * RS2: cancela una reserva pendiente o aprobada que todavía no terminó, y libera el horario. RS4: la
 * cancela también el residente que la pidió; se avisa a la otra parte. RP2 y RP3: anula los cargos sin
 * pagar y deja a favor de la vivienda lo que se devuelve; si el residente cancela tarde una reserva
 * confirmada, lo pagado de la reserva queda para el condominio (ReservationCharges::outcome).
 */
final class CancelReservation
{
    public function __construct(
        private readonly ReservationNotices $notices,
        private readonly ReservationCharges $charges,
    ) {}

    public function handle(Reservation $reservation, ?int $cancelledBy, ?string $reason): Reservation
    {
        if (! $reservation->status->holds()) {
            throw ValidationException::withMessages(['reservation' => __('Esa reserva ya no está vigente.')]);
        }

        if ($reservation->ends_at->isPast()) {
            throw ValidationException::withMessages(['reservation' => __('Esa reserva ya terminó.')]);
        }

        // Quien no es el residente que la pidió es la administración.
        $byManagement = $reservation->by_administration || $cancelledBy === null || $cancelledBy !== $reservation->requested_by;

        DB::transaction(function () use ($reservation, $cancelledBy, $reason, $byManagement): void {
            $outcome = $this->charges->settle($reservation, $byManagement, $cancelledBy);

            $reservation->fill([
                'status' => ReservationStatus::Cancelled,
                'decided_by' => $cancelledBy,
                'decided_at' => now(),
                'decision_note' => $reason,
                'refunded_amount' => $outcome['refund'],
                'kept_amount' => $outcome['kept'],
            ])->save();
        });

        $this->notices->cancelled($reservation, $cancelledBy);

        return $reservation;
    }
}
