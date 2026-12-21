<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Actions;

use App\Modules\Reservations\Enums\ReservationStatus;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Reservations\Support\ReservationNotices;
use Illuminate\Validation\ValidationException;

/**
 * RS2: cancela una reserva pendiente o aprobada que todavía no terminó, y libera el horario. RS4: la
 * cancela también el residente que la pidió; se avisa a la otra parte.
 */
final class CancelReservation
{
    public function __construct(private readonly ReservationNotices $notices) {}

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

        $this->notices->cancelled($reservation, $cancelledBy);

        return $reservation;
    }
}
