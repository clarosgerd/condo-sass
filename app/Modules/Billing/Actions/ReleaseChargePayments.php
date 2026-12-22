<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Enums\LedgerDirection;
use App\Modules\Billing\Enums\LedgerSource;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Billing\Models\PaymentAllocation;
use App\Modules\Billing\Support\SystemAccounts;
use App\Modules\Billing\Support\UnitBillingLock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * RP3: anula un cargo que ya tiene abonos y deja lo abonado como saldo a favor de la vivienda, para
 * reintegrarlo después (G4). Lo usan las reservas canceladas que devuelven plata. Un cargo sin abonos
 * se anula como siempre (VoidCharge).
 *
 * Es la única salida de una asignación (G1): se borran las del cargo, y el libro guarda el movimiento.
 * - El débito del cargo se revierte, como en una anulación.
 * - Lo abonado pasa de la cuenta del cargo a EXPEN, donde vive el saldo a favor (débito en la cuenta del
 *   cargo, crédito en EXPEN). El saldo total de la vivienda baja en lo que se anuló sin pagar.
 *
 * Mientras no se reintegre, ese saldo a favor cubre los próximos cargos de la vivienda, como cualquier
 * otro.
 */
final class ReleaseChargePayments
{
    public function __construct(
        private readonly VoidCharge $void,
        private readonly ReverseLedgerEntry $reverse,
        private readonly PostLedgerEntry $ledger,
    ) {}

    /** @return int lo que quedó a favor, en centavos */
    public function handle(Charge $charge, string $reason, ?int $releasedBy = null): int
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('Indicá por qué se anula el cargo.')]);
        }

        return DB::transaction(function () use ($charge, $reason, $releasedBy): int {
            UnitBillingLock::acquire($charge->unit_id);
            $charge = Charge::query()->with('account')->lockForUpdate()->findOrFail($charge->id);

            if ($charge->status === ChargeStatus::Void) {
                throw ValidationException::withMessages(['reason' => __('El cargo ya está anulado.')]);
            }

            if ($charge->status === ChargeStatus::Pending) {
                $this->void->handle($charge, $reason, $releasedBy);

                return 0;
            }

            $debit = LedgerEntry::query()
                ->where('source_type', LedgerSource::Charge)
                ->where('source_id', $charge->id)
                ->where('direction', LedgerDirection::Debit)
                ->whereNull('reversal_of')
                ->first() ?? throw new LogicException("El cargo {$charge->id} no tiene su débito en el libro.");

            $this->reverse->handle($debit, __('Anulación: :reason', ['reason' => $reason]));

            $credit = Account::query()->where('code', SystemAccounts::CREDIT)->where('is_system', true)->sole();
            $allocations = PaymentAllocation::query()->where('charge_id', $charge->id)->orderBy('id')->get();
            $released = 0;

            foreach ($allocations as $allocation) {
                $released += $allocation->amount;

                if ($charge->account_id !== $credit->id) {
                    $description = __('A favor por anulación: :concept', ['concept' => $charge->concept]);
                    $this->ledger->handle($charge->unit_id, $charge->account, LedgerDirection::Debit, $allocation->amount, LedgerSource::Payment, $allocation->payment_id, description: $description);
                    $this->ledger->handle($charge->unit_id, $credit, LedgerDirection::Credit, $allocation->amount, LedgerSource::Payment, $allocation->payment_id, description: $description);
                }
            }

            PaymentAllocation::query()->where('charge_id', $charge->id)->delete();

            $charge->forceFill([
                'paid_amount' => 0,
                'status' => ChargeStatus::Void,
                'voided_at' => CarbonImmutable::now(),
                'voided_by' => $releasedBy,
                'void_reason' => $reason,
            ])->save();

            return $released;
        });
    }
}
