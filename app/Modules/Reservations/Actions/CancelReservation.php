<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Actions;

use App\Modules\Reservations\Enums\ReservationStatus;
use App\Modules\Reservations\Models\Reservation;
use Illuminate\Validation\ValidationException;

/**
 * RS2: cancela una reserva pendiente o aprobada que todavía no terminó, y libera el horario.
 */
final class CancelReservation
{
    public function handle(Reservation $reservation, ?int $cancelledBy, ?string $reason): Reservation
    {
        if (! $reservation->status->holds()) {
            throw ValidationException::withMessages(['reservation' => __('Esa reserva ya no está vigente.')]);
        }

        if ($reservation->ends_at->isPast()) {
            throw ValidationException::withMessages(['reservation' => __('Esa reserva ya terminó.')]);
        }

        $reservation->fill([
            'status' => ReservationStatus::Cancelled,
            'decided_by' => $cancelledBy,
            'decided_at' => now(),
            'decision_note' => $reason,
        ])->save();

        return $reservation;
    }
}
