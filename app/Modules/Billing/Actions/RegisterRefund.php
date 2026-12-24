<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\LedgerDirection;
use App\Modules\Billing\Enums\LedgerSource;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Refund;
use App\Modules\Billing\Support\SystemAccounts;
use App\Modules\Billing\Support\Treasuries;
use App\Modules\Billing\Support\UnitBillingLock;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * G4 (BIL-10): devuelve a la vivienda parte de lo que un abono dejó a favor.
 *
 * - No puede superar lo que el abono tiene a favor (lo abonado menos lo asignado a cargos y lo ya
 *   reintegrado). Con el candado de la vivienda, un reintegro y una asignación no usan el mismo
 *   saldo a la vez.
 * - En el libro, un débito en EXPEN, donde estaba el saldo a favor: la vivienda deja de tenerlo y
 *   ya no cubre cargos que lleguen después.
 */
final class RegisterRefund
{
    public function __construct(
        private readonly PostLedgerEntry $ledger,
        private readonly DescribeActiveCondominium $condominium,
    ) {}

    /**
     * @param  array{method: PaymentMethod, amount: int, refunded_on: CarbonImmutable, reason: string, reference?: string|null, treasury_id?: int|null}  $data
     */
    public function handle(Payment $payment, array $data, ?int $recordedBy = null): Refund
    {
        if ($data['amount'] <= 0) {
            throw new InvalidArgumentException('El monto del reintegro tiene que ser positivo.');
        }

        $reason = trim($data['reason']);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('Contá por qué se devuelve el dinero.')]);
        }

        $place = $this->condominium->handle();
        $today = CarbonImmutable::now($place['timezone'])->startOfDay();

        if ($data['refunded_on']->greaterThan($today)) {
            throw ValidationException::withMessages(['refunded_on' => __('La fecha del reintegro no puede ser futura.')]);
        }

        if ($data['refunded_on']->lessThan($payment->paid_on)) {
            throw ValidationException::withMessages(['refunded_on' => __('No puede ser anterior al abono (:date).', ['date' => $payment->paid_on->format('d/m/Y')])]);
        }

        return DB::transaction(function () use ($payment, $data, $reason, $recordedBy, $place, $today): Refund {
            UnitBillingLock::acquire($payment->unit_id);

            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $available = $payment->unallocated();

            if ($data['amount'] > $available) {
                throw ValidationException::withMessages(['amount' => $available === 0
                    ? __('Este abono ya no tiene saldo a favor para reintegrar.')
                    : __('Se puede reintegrar hasta :amount, lo que el abono tiene a favor.', ['amount' => Money::format($available, $place['currency'])])]);
            }

            $refund = Refund::query()->create([
                'unit_id' => $payment->unit_id,
                'payment_id' => $payment->id,
                'method' => $data['method'],
                'treasury_id' => Treasuries::resolve($data['treasury_id'] ?? null, $data['method']->value)->id,
                'amount' => $data['amount'],
                'refunded_on' => $data['refunded_on']->toDateString(),
                'reason' => $reason,
                'reference' => $data['reference'] ?? null,
                'recorded_by' => $recordedBy,
            ]);

            $day = CarbonImmutable::parse($data['refunded_on']->toDateString(), $place['timezone']);
            $this->ledger->handle(
                $payment->unit_id,
                Account::query()->where('code', SystemAccounts::CREDIT)->where('is_system', true)->sole(),
                LedgerDirection::Debit,
                $refund->amount,
                LedgerSource::Refund,
                $refund->id,
                $day->equalTo($today) ? CarbonImmutable::now() : $day->utc(),
                __('Reintegro: :reason', ['reason' => $reason]),
            );

            return $refund;
        });
    }
}
