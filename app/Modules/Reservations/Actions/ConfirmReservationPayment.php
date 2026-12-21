<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Actions;

use App\Modules\Reservations\Enums\ReservationStatus;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Reservations\Support\ReservationNotices;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * RP1 (RES-08): la administración confirma que llegó el pago de la reserva y la reserva queda aprobada.
 * No vence sola: espera hasta que la confirmen o la cancelen. Se le avisa a quien la pidió.
 */
final class ConfirmReservationPayment
{
    public function __construct(private readonly ReservationNotices $notices) {}

    public function handle(Reservation $reservation, ?int $confirmedBy): Reservation
    {
        $confirmed = DB::transaction(function () use ($reservation, $confirmedBy): Reservation {
            $locked = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ReservationStatus::AwaitingPayment) {
                throw ValidationException::withMessages(['reservation' => __('Esa reserva no está esperando el pago.')]);
            }

            $locked->fill([
                'status' => ReservationStatus::Approved,
                'payment_confirmed_by' => $confirmedBy,
                'payment_confirmed_at' => now(),
            ])->save();

            return $locked->setRelation('amenity', $reservation->amenity);
        });

        $this->notices->paymentConfirmed($confirmed, $confirmedBy);

        return $confirmed;
    }
}
