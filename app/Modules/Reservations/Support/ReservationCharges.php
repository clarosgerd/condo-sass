<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Support;

use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\ReleaseChargePayments;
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
 * Los cargos siguen las reglas de cobranza: un abono cubre primero lo más viejo. RP3: al cancelar, lo que
 * se devuelve queda a favor de la vivienda para el reintegro.
 */
final class ReservationCharges
{
    public function __construct(
        private readonly CreateCharge $charges,
        private readonly EnsureSystemAccounts $accounts,
        private readonly ReleaseChargePayments $release,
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
     * RP3: qué pasaría con la plata si se cancela ahora. Se devuelve todo lo pagado, salvo la reserva de
     * una reserva confirmada que cancela el residente con menos anticipación que la del área: esa queda
     * para el condominio. El saldo y la garantía se devuelven siempre; si cancela la administración, todo.
     *
     * @return array{refund: int, kept: int, late: bool}
     */
    public function outcome(Reservation $reservation, bool $byManagement): array
    {
        $charges = $this->charges($reservation);
        $paid = array_sum(array_map(fn (Charge $charge): int => $charge->status === ChargeStatus::Void ? 0 : $charge->paid_amount, $charges));
        $late = $reservation->refund_notice_days > 0
            ? now()->greaterThan($reservation->starts_at->copy()->subDays($reservation->refund_notice_days))
            : $reservation->starts_at->isPast();
        $booking = $charges[$reservation->booking_charge_id] ?? null;
        // Solo la reserva del precio se pierde, y solo si estaba pagada entera (la reserva confirmada).
        $forfeits = ! $byManagement && $late && $reservation->price > 0
            && $booking !== null && $booking->status === ChargeStatus::Paid;
        $kept = $forfeits ? $booking->paid_amount : 0;

        return ['refund' => $paid - $kept, 'kept' => $kept, 'late' => $late];
    }

    /**
     * RP3: al cancelar, deja la plata como dice outcome(): anula los cargos sin pagar, pasa a saldo a
     * favor lo que se devuelve (para el reintegro) y deja pagada la reserva que se pierde. Corre dentro
     * de la transacción de quien la llama.
     *
     * @return array{refund: int, kept: int, late: bool}
     */
    public function settle(Reservation $reservation, bool $byManagement, ?int $by): array
    {
        $outcome = $this->outcome($reservation, $byManagement);

        foreach ($this->charges($reservation) as $id => $charge) {
            if ($charge->status === ChargeStatus::Void || ($outcome['kept'] > 0 && $id === $reservation->booking_charge_id)) {
                continue;
            }

            $this->release->handle($charge, __('Reserva cancelada'), $by);
        }

        return $outcome;
    }

    /**
     * Los cargos de la reserva por id (la garantía puede ser también la que confirma).
     *
     * @return array<int, Charge>
     */
    private function charges(Reservation $reservation): array
    {
        $ids = array_values(array_unique(array_filter([$reservation->booking_charge_id, $reservation->balance_charge_id, $reservation->deposit_charge_id])));

        return $ids === [] ? [] : Charge::query()->whereKey($ids)->get()->keyBy('id')->all();
    }

    /**
     * RP4: los cargos de la reserva con lo pagado, para la app. Usa las relaciones (cargalas con `with`
     * en los listados). Si el uso es gratis, la garantía es también la que confirma: va una sola vez.
     *
     * @return list<array{kind: string, concept: string, amount: int, paid_amount: int, due_date: string, status: array{value: string, label: string}}>
     */
    public static function summary(Reservation $reservation): array
    {
        $rows = [];

        foreach (['booking' => $reservation->bookingCharge, 'balance' => $reservation->balanceCharge, 'deposit' => $reservation->depositCharge] as $kind => $charge) {
            if ($charge === null) {
                continue;
            }

            $rows[$charge->id] = [
                'kind' => $kind,
                'concept' => $charge->concept,
                'amount' => $charge->amount,
                'paid_amount' => $charge->paid_amount,
                'due_date' => $charge->due_date->toDateString(),
                'status' => ['value' => $charge->status->value, 'label' => $charge->status->label()],
            ];
        }

        return array_values($rows);
    }

    /** Si el cargo que confirma la reserva ya está pagado. */
    public function confirmed(Reservation $reservation): bool
    {
        return $reservation->booking_charge_id !== null
            && Charge::query()->whereKey($reservation->booking_charge_id)->where('status', ChargeStatus::Paid)->exists();
    }
}
