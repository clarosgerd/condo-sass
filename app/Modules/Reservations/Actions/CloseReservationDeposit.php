<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Actions;

use App\Modules\Billing\Actions\ReleaseChargePayments;
use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Models\Charge;
use App\Modules\Reservations\Enums\DepositOutcome;
use App\Modules\Reservations\Enums\ReservationStatus;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Reservations\Support\ReservationNotices;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * RP4 (RES-08): después del uso, la administración cierra la garantía. Entera o nada:
 *
 * - Devuelta: lo pagado queda a favor de la vivienda (`ReleaseChargePayments`) y se devuelve en efectivo
 *   o transferencia con un reintegro desde el abono. Si no estaba pagada, se anula el cargo.
 * - Retenida: solo si está pagada entera y con motivo (algo roto, el área sin limpiar). El cargo queda
 *   pagado en la cuenta de garantías.
 *
 * Se le avisa a quien la pidió.
 */
final class CloseReservationDeposit
{
    public function __construct(
        private readonly ReleaseChargePayments $release,
        private readonly ReservationNotices $notices,
    ) {}

    /**
     * @return array{reservation: Reservation, amount: int} `amount`: lo devuelto (a favor de la vivienda) o lo retenido, en centavos
     */
    public function handle(Reservation $reservation, DepositOutcome $outcome, ?string $note, ?int $closedBy): array
    {
        $note = trim((string) $note);
        $note = $note === '' ? null : $note;

        $closed = DB::transaction(function () use ($reservation, $outcome, $note, $closedBy): array {
            $locked = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ReservationStatus::Approved || $locked->deposit_charge_id === null) {
                throw ValidationException::withMessages(['reservation' => __('Esa reserva no tiene garantía para cerrar.')]);
            }

            if ($locked->deposit_outcome !== null) {
                throw ValidationException::withMessages(['reservation' => __('La garantía de esta reserva ya se cerró.')]);
            }

            if ($locked->ends_at->isFuture()) {
                throw ValidationException::withMessages(['reservation' => __('La garantía se cierra después del uso.')]);
            }

            $charge = Charge::query()->findOrFail($locked->deposit_charge_id);

            if ($outcome === DepositOutcome::Kept) {
                if ($note === null) {
                    throw ValidationException::withMessages(['note' => __('Contá por qué se retiene la garantía.')]);
                }

                if ($charge->status !== ChargeStatus::Paid) {
                    throw ValidationException::withMessages(['outcome' => __('La garantía no está pagada entera: no se puede retener.')]);
                }

                $amount = $charge->paid_amount;
            } else {
                $amount = $charge->status === ChargeStatus::Void ? 0 : $this->release->handle($charge, __('Garantía devuelta'), $closedBy);
            }

            $locked->forceFill([
                'deposit_outcome' => $outcome,
                'deposit_note' => $note,
                'deposit_closed_by' => $closedBy,
                'deposit_closed_at' => now(),
            ])->save();

            return ['reservation' => $locked->setRelation('amenity', $reservation->amenity), 'amount' => $amount];
        });

        $this->notices->depositClosed($closed['reservation'], $closedBy, $closed['amount']);

        return $closed;
    }
}
