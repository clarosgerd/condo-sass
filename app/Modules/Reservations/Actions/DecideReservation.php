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
 * RS4 (RES-05): la administración aprueba o rechaza un pedido pendiente, y se le avisa a quien lo pidió.
 * Rechazarlo libera el horario. Un pedido cuyo horario ya empezó no se aprueba: solo se rechaza. RP1: si
 * la reserva tiene algo para pagar, aprobarla la deja esperando pago. RP2: y le genera sus cargos.
 */
final class DecideReservation
{
    public function __construct(
        private readonly ReservationNotices $notices,
        private readonly ReservationCharges $charges,
    ) {}

    public function handle(Reservation $reservation, bool $approve, ?int $decidedBy, ?string $note): Reservation
    {
        $decided = DB::transaction(function () use ($reservation, $approve, $decidedBy, $note): Reservation {
            $locked = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ReservationStatus::Pending) {
                throw ValidationException::withMessages(['reservation' => __('Ese pedido ya tiene respuesta.')]);
            }

            if ($approve && $locked->starts_at->isPast()) {
                throw ValidationException::withMessages(['reservation' => __('Ese horario ya empezó: el pedido solo se puede rechazar.')]);
            }

            $locked->fill([
                'status' => match (true) {
                    ! $approve => ReservationStatus::Rejected,
                    $locked->charges() => ReservationStatus::AwaitingPayment,
                    default => ReservationStatus::Approved,
                },
                'decided_by' => $decidedBy,
                'decided_at' => now(),
                'decision_note' => $note,
            ])->save();

            $locked->setRelation('amenity', $reservation->amenity);

            if ($locked->status === ReservationStatus::AwaitingPayment) {
                $this->charges->create($locked);
            }

            return $locked;
        });

        $this->notices->decided($decided, $decidedBy);

        return $decided;
    }
}
