<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Enums\LedgerDirection;
use App\Modules\Billing\Enums\LedgerSource;
use App\Modules\Billing\Events\ChargePaid;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentAllocation;
use App\Modules\Billing\Support\SystemAccounts;
use App\Modules\Billing\Support\UnitBillingLock;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * G1 (BIL-07): asigna lo que la vivienda tiene a favor a sus cargos abiertos, del más antiguo al más
 * nuevo (período, vencimiento). Lo llaman el registro de un abono y la creación de cargos, así un
 * saldo a favor cubre solo los cargos que llegan después.
 *
 * En el libro:
 * - Lo que un abono nuevo cubre se acredita en la cuenta del cargo; lo que sobra, en EXPEN como saldo
 *   a favor.
 * - Cuando un saldo a favor de antes cubre un cargo de otra cuenta, se pasa de EXPEN a esa cuenta
 *   (débito en EXPEN, crédito en la del cargo). El saldo total de la vivienda no cambia.
 *
 * Corre dentro de la transacción de quien lo llama, con un candado por vivienda: dos abonos o un
 * abono y una generación de la misma vivienda no se pisan.
 */
final class ApplyUnitCredit
{
    public function __construct(
        private readonly PostLedgerEntry $ledger,
        private readonly DescribeActiveCondominium $condominium,
    ) {}

    /**
     * @param  Payment|null  $fresh  el abono recién registrado, todavía sin asientos
     * @return list<PaymentAllocation>
     */
    public function handle(int $unitId, ?Payment $fresh = null): array
    {
        return DB::transaction(function () use ($unitId, $fresh): array {
            UnitBillingLock::acquire($unitId);

            $credit = $this->creditAccount();
            $payments = $this->paymentsWithBalance($unitId);
            $allocations = [];

            if ($payments !== []) {
                $charges = Charge::query()
                    ->where('unit_id', $unitId)
                    ->whereIn('status', [ChargeStatus::Pending, ChargeStatus::Partial])
                    ->with('account')
                    ->orderBy('period')->orderBy('due_date')->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($charges as $charge) {
                    foreach ($payments as $i => [$payment, $available]) {
                        $due = $charge->balance();

                        if ($due === 0) {
                            break;
                        }

                        if ($available === 0) {
                            continue;
                        }

                        $amount = min($due, $available);
                        $payments[$i][1] -= $amount;
                        $allocations[] = $this->allocate($payment, $charge, $amount, $credit, $payment->is($fresh));
                    }
                }
            }

            if ($fresh !== null) {
                $left = $fresh->unallocated();

                if ($left > 0) {
                    $this->ledger->handle($unitId, $credit, LedgerDirection::Credit, $left, LedgerSource::Payment, $fresh->id, $this->occurredAt($fresh), __('Saldo a favor'));
                }
            }

            return $allocations;
        });
    }

    private function allocate(Payment $payment, Charge $charge, int $amount, Account $credit, bool $isFresh): PaymentAllocation
    {
        $allocation = PaymentAllocation::query()->create([
            'payment_id' => $payment->id,
            'charge_id' => $charge->id,
            'amount' => $amount,
        ]);

        // paid_amount no es asignable en masa: solo lo mueve la asignación de abonos.
        $paid = $charge->paid_amount + $amount;
        $charge->forceFill([
            'paid_amount' => $paid,
            'status' => $paid >= $charge->amount ? ChargeStatus::Paid : ChargeStatus::Partial,
        ])->save();

        if ($charge->status === ChargeStatus::Paid) {
            // RP2: otros módulos (reservas) se enteran cuando un cargo queda pagado, después del commit.
            event(new ChargePaid($charge->condominium_id, $charge->id));
        }

        if ($isFresh) {
            $this->ledger->handle($charge->unit_id, $charge->account, LedgerDirection::Credit, $amount, LedgerSource::Payment, $payment->id, $this->occurredAt($payment), $charge->concept);
        } elseif ($charge->account_id !== $credit->id) {
            // El saldo a favor ya está acreditado en EXPEN: se pasa a la cuenta del cargo.
            $description = __('Saldo a favor aplicado: :concept', ['concept' => $charge->concept]);
            $this->ledger->handle($charge->unit_id, $credit, LedgerDirection::Debit, $amount, LedgerSource::Payment, $payment->id, description: $description);
            $this->ledger->handle($charge->unit_id, $charge->account, LedgerDirection::Credit, $amount, LedgerSource::Payment, $payment->id, description: $description);
        }

        return $allocation;
    }

    /**
     * Abonos de la vivienda con algo a favor (sin asignar ni reintegrar), del más viejo al más nuevo, con lo que les queda.
     *
     * @return list<array{0: Payment, 1: int}>
     */
    private function paymentsWithBalance(int $unitId): array
    {
        $payments = Payment::query()
            ->where('unit_id', $unitId)
            ->withSum('allocations', 'amount')
            ->withSum('refunds', 'amount')
            ->orderBy('paid_on')->orderBy('id')
            ->get();

        $open = [];

        foreach ($payments as $payment) {
            // Lo reintegrado (G4) ya se devolvió: no cubre cargos.
            $left = $payment->amount - (int) $payment->getAttribute('allocations_sum_amount') - (int) $payment->getAttribute('refunds_sum_amount');

            if ($left > 0) {
                $open[] = [$payment, $left];
            }
        }

        return $open;
    }

    /** EXPEN: la cuenta de sistema donde se asienta el saldo a favor. */
    private function creditAccount(): Account
    {
        return Account::query()->where('code', SystemAccounts::CREDIT)->where('is_system', true)->sole();
    }

    /**
     * En el libro, el abono ocurre el día del pago, en la hora del condominio: ahora si pagó hoy, al
     * empezar ese día si es de antes.
     */
    private function occurredAt(Payment $payment): CarbonImmutable
    {
        $timezone = $this->condominium->handle()['timezone'];
        $day = CarbonImmutable::parse($payment->paid_on->toDateString(), $timezone);

        return $day->isSameDay(CarbonImmutable::now($timezone)) ? CarbonImmutable::now() : $day->utc();
    }
}
