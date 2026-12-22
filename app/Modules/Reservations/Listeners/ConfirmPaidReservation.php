<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Listeners;

use App\Modules\Billing\Events\ChargePaid;
use App\Modules\Reservations\Actions\ConfirmReservationPayment;
use App\Modules\Reservations\Enums\ReservationStatus;
use App\Modules\Reservations\Models\Reservation;
use App\Shared\Tenancy\TenantContext;

/**
 * RP2 (RES-08): cuando se paga el cargo que confirma una reserva que espera el pago, la reserva queda
 * aprobada y se le avisa a quien la pidió. Corre en el condominio del cargo.
 */
final class ConfirmPaidReservation
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly ConfirmReservationPayment $confirm,
    ) {}

    public function handle(ChargePaid $event): void
    {
        $this->tenant->run($event->condominiumId, function () use ($event): void {
            $reservation = Reservation::query()->with('amenity')
                ->where('booking_charge_id', $event->chargeId)
                ->where('status', ReservationStatus::AwaitingPayment)
                ->first();

            if ($reservation !== null) {
                $this->confirm->handle($reservation, null);
            }
        });
    }
}
