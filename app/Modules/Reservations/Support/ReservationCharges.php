<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Support;

use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\VoidCharge;
use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Support\SystemAccounts;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;

/**
 * @internal RP2 (RES-08): los cargos de una reserva paga en la cuenta de la vivienda, con los montos que
 * la reserva copió del área.
 *
 * - Reserva (RESER): lo que se paga al reservar; vence hoy y confirma la reserva al pagarse.
 * - Saldo (RESER): el resto del precio; vence `balance_due_days` antes del uso (nunca antes de hoy).
 * - Garantía (GARAN, en custodia): vence con el saldo. Si el uso es gratis, es lo que confirma: vence hoy.
 *
 * Los cargos siguen las reglas de cobranza: un abono cubre primero lo más viejo.
 */
final class ReservationCharges
{
    public function __construct(
        private readonly CreateCharge $charges,
        private readonly EnsureSystemAccounts $accounts,
        private readonly VoidCharge $void,
        private readonly DescribeActiveCondominium $condominium,
    ) {}

    /** Corre dentro de la transacción de quien la llama. No hace nada si ya los tiene o no hay nada que cobrar. */
    public function create(Reservation $reservation): void
    {
        if ($reservation->booking_charge_id !== null || ! $reservation->charges()) {
            return;
        }

        $timezone = $this->condominium->handle()['timezone'];
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $day = $reservation->starts_at->toImmutable()->setTimezone($timezone)->startOfDay();
        $balanceDue = $day->subDays($reservation->balance_due_days)->max($today);
        $label = __(':amenity del :date', ['amenity' => $reservation->amenity->name, 'date' => $day->format('d/m/Y')]);
        $charge = fn (string $code, string $concept, int $amount, CarbonImmutable $due): Charge => $this->charges->handle($this->accounts->onDemand($code), [
            'unit_id' => $reservation->unit_id,
            'concept' => mb_strimwidth($concept, 0, 150, '…'),
            'amount' => $amount,
            'period' => $today,
            'due_date' => $due,
        ]);

        $ids = [];

        if ($reservation->price > 0) {
            $ids['booking_charge_id'] = $charge(SystemAccounts::RESERVATIONS, __('Reserva: :label', ['label' => $label]), $reservation->booking_amount, $today)->id;

            if ($reservation->price > $reservation->booking_amount) {
                $ids['balance_charge_id'] = $charge(SystemAccounts::RESERVATIONS, __('Saldo: :label', ['label' => $label]), $reservation->price - $reservation->booking_amount, $balanceDue)->id;
            }
        }

        if ($reservation->deposit > 0) {
            $ids['deposit_charge_id'] = $charge(SystemAccounts::DEPOSITS, __('Garantía: :label', ['label' => $label]), $reservation->deposit, $reservation->price > 0 ? $balanceDue : $today)->id;
            $ids['booking_charge_id'] ??= $ids['deposit_charge_id'];
        }

        $reservation->forceFill($ids)->save();
    }

    /**
     * Al cancelar: anula los cargos de la reserva que no tienen nada pagado. Los que tienen algo pagado
     * quedan; se resuelven con la devolución.
     */
    public function voidUnpaid(Reservation $reservation, ?int $by): void
    {
        $ids = array_values(array_unique(array_filter([$reservation->booking_charge_id, $reservation->balance_charge_id, $reservation->deposit_charge_id])));

        foreach (Charge::query()->whereKey($ids)->where('status', ChargeStatus::Pending)->get() as $charge) {
            $this->void->handle($charge, __('Reserva cancelada'), $by);
        }
    }

    /** Si el cargo que confirma la reserva ya está pagado. */
    public function confirmed(Reservation $reservation): bool
    {
        return $reservation->booking_charge_id !== null
            && Charge::query()->whereKey($reservation->booking_charge_id)->where('status', ChargeStatus::Paid)->exists();
    }
}
