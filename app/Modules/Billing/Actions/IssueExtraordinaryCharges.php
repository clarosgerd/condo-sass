<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\LedgerDirection;
use App\Modules\Billing\Enums\LedgerSource;
use App\Modules\Billing\Enums\RateMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\ChargeBatch;
use App\Modules\Billing\Support\BillingNotices;
use App\Modules\Billing\Support\ChargePeriod;
use App\Modules\Billing\Support\ExtraordinaryPlan;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PL1 (doc 21): emite una cuota extraordinaria a todas las viviendas cobrables: concepto, monto (fijo
 * por vivienda o un total repartido por alícuota) y fecha límite propios. Queda como un lote con
 * esos datos; cada cargo tiene su débito en el libro y la mora sale de la regla de la cuenta.
 *
 * Idempotente como GenerateCharges: las viviendas que ya tienen esa cuota (cuenta, mes y concepto)
 * se saltean, así repetirla solo crea las que faltan. La cuenta se bloquea mientras se emite y el
 * índice charges_extraordinary_unique lo garantiza igual.
 */
final class IssueExtraordinaryCharges
{
    public function __construct(
        private readonly ListBillableUnits $units,
        private readonly DescribeActiveCondominium $condominium,
        private readonly PostLedgerEntry $ledger,
        private readonly ApplyUnitCredit $credit,
        private readonly BillingNotices $notices,
    ) {}

    /**
     * @param  array{concept: string, period: CarbonImmutable, due_date: CarbonImmutable, method: RateMethod, amount: int}  $data
     */
    public function handle(Account $account, array $data, ?int $issuedBy = null): ChargeBatch
    {
        $condominium = $this->condominium->handle();
        $period = $data['period']->startOfMonth();
        $today = CarbonImmutable::now($condominium['timezone'])->startOfDay();

        ChargePeriod::ensureAllowed($period, $condominium['current_month']);

        if ($data['due_date']->lessThan($today)) {
            throw ValidationException::withMessages(['due_date' => __('La fecha límite no puede ser anterior a hoy.')]);
        }

        if ($data['method'] === RateMethod::ByType) {
            throw ValidationException::withMessages(['method' => __('Una cuota extraordinaria es un monto fijo por vivienda o un total por alícuota.')]);
        }

        $batch = DB::transaction(function () use ($account, $data, $period, $issuedBy, $condominium): ChargeBatch {
            $account = Account::query()->lockForUpdate()->findOrFail($account->id);

            if (! $account->is_active || $account->type !== AccountType::Income) {
                throw ValidationException::withMessages(['account_id' => __('Solo se emiten cuotas de cuentas de ingreso activas.')]);
            }

            $plan = ExtraordinaryPlan::for($account, $data['concept'], $period, $data['method'], $data['amount'], $this->units->handle());
            $toCreate = $plan->toCreate();

            if ($toCreate === []) {
                throw ValidationException::withMessages(['concept' => __('No hay cargos nuevos para emitir: todas las viviendas ya tienen esta cuota o no les toca monto.')]);
            }

            $batch = ChargeBatch::query()->create([
                'account_id' => $account->id,
                'period' => $period->toDateString(),
                'charges_count' => count($toCreate),
                'total' => array_sum(array_column($toCreate, 'amount')),
                'generated_by' => $issuedBy,
                'concept' => $data['concept'],
                'due_date' => $data['due_date']->toDateString(),
                'method' => $data['method'],
                'amount' => $data['amount'],
            ]);

            $occurredAt = CarbonImmutable::parse($period->toDateString(), $condominium['timezone'])->utc();

            foreach ($toCreate as $unit) {
                $charge = Charge::query()->create([
                    'charge_batch_id' => $batch->id,
                    'unit_id' => $unit['id'],
                    'account_id' => $account->id,
                    'period' => $period->toDateString(),
                    'concept' => $data['concept'],
                    'amount' => $unit['amount'],
                    'due_date' => $data['due_date']->toDateString(),
                    'extraordinary' => true,
                ]);

                $this->ledger->handle($unit['id'], $account, LedgerDirection::Debit, $unit['amount'], LedgerSource::Charge, $charge->id, $occurredAt, $data['concept']);
            }

            foreach ($toCreate as $unit) {
                $this->credit->handle($unit['id']);
            }

            return $batch;
        });

        $this->notices->chargesOfBatch($batch->id);

        return $batch;
    }
}
