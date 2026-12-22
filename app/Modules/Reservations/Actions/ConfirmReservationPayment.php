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
 * RP1 (RES-08): la administración confirma que llegó el pago de la reserva y la reserva queda aprobada.
 * No vence sola: espera hasta que la confirmen o la cancelen. Se le avisa a quien la pidió. RP2: si la
 * reserva tiene cargos, se confirma sola cuando se paga el que la confirma (`$confirmedBy` null); a mano
 * solo se confirman las de antes de los cargos.
 */
final class ConfirmReservationPayment
{
    public function __construct(
        private readonly ReservationNotices $notices,
        private readonly ReservationCharges $charges,
    ) {}

    public function handle(Reservation $reservation, ?int $confirmedBy): Reservation
    {
        $confirmed = DB::transaction(function () use ($reservation, $confirmedBy): Reservation {
            $locked = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ReservationStatus::AwaitingPayment) {
                throw ValidationException::withMessages(['reservation' => __('Esa reserva no está esperando el pago.')]);
            }

            if ($locked->booking_charge_id !== null && ! $this->charges->confirmed($locked)) {
                throw ValidationException::withMessages(['reservation' => __('Registrá el pago en Abonos: la reserva se confirma sola cuando se paga.')]);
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
