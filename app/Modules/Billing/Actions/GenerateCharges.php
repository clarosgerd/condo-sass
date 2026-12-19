<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\LedgerDirection;
use App\Modules\Billing\Enums\LedgerSource;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\ChargeBatch;
use App\Modules\Billing\Support\BillingNotices;
use App\Modules\Billing\Support\ChargePeriod;
use App\Modules\Billing\Support\ChargePlan;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * F2 (BIL-03): genera los cargos de una cuenta para un período, con la tarifa vigente en ese mes.
 * Cada cargo copia su monto y vence el día de la cuenta; cada uno tiene su débito en el libro.
 *
 * Es idempotente: las viviendas que ya tienen el cargo del período se saltean, así repetirla solo
 * crea los que faltan (una vivienda nueva, una tarifa cargada después). Dos generaciones a la vez de
 * la misma cuenta se esperan (bloqueo de la cuenta), y el índice único parcial de charges lo
 * garantiza igual.
 */
final class GenerateCharges
{
    public function __construct(
        private readonly ListBillableUnits $units,
        private readonly DescribeActiveCondominium $condominium,
        private readonly PostLedgerEntry $ledger,
        private readonly ApplyUnitCredit $credit,
        private readonly BillingNotices $notices,
    ) {}

    public function handle(Account $account, CarbonImmutable $period, ?int $generatedBy = null): ChargeBatch
    {
        $condominium = $this->condominium->handle();
        $period = $period->startOfMonth();

        ChargePeriod::ensureAllowed($period, $condominium['current_month']);

        $batch = DB::transaction(function () use ($account, $period, $generatedBy, $condominium): ChargeBatch {
            // Bloquea la cuenta: otra generación de la misma cuenta espera a que esta termine.
            $account = Account::query()->lockForUpdate()->findOrFail($account->id);

            if (! $account->is_active || $account->type !== AccountType::Income) {
                throw ValidationException::withMessages(['account_id' => __('Solo se generan cargos de cuentas de ingreso activas.')]);
            }

            $plan = ChargePlan::for($account, $period, $this->units->handle());

            if ($plan->rate === null) {
                throw ValidationException::withMessages(['period' => __('La cuenta :code no tiene tarifa en :month.', [
                    'code' => $account->code,
                    'month' => $period->format('m/Y'),
                ])]);
            }

            $toCreate = $plan->toCreate();

            if ($toCreate === []) {
                throw ValidationException::withMessages(['period' => __('No hay cargos nuevos para generar: todas las viviendas ya tienen el de :month o no tienen monto.', [
                    'month' => $period->format('m/Y'),
                ])]);
            }

            $batch = ChargeBatch::query()->create([
                'account_id' => $account->id,
                'period' => $period->toDateString(),
                'charges_count' => count($toCreate),
                'total' => array_sum(array_column($toCreate, 'amount')),
                'generated_by' => $generatedBy,
            ]);

            $dueDate = $account->dueDateFor($period);
            // En el libro, el cargo ocurre al empezar el período, en la hora del condominio.
            $occurredAt = CarbonImmutable::parse($period->toDateString(), $condominium['timezone'])->utc();

            foreach ($toCreate as $unit) {
                $charge = Charge::query()->create([
                    'charge_batch_id' => $batch->id,
                    'unit_id' => $unit['id'],
                    'account_id' => $account->id,
                    'period' => $period->toDateString(),
                    'concept' => $plan->concept(),
                    'amount' => $unit['amount'],
                    'due_date' => $dueDate->toDateString(),
                ]);

                $this->ledger->handle($unit['id'], $account, LedgerDirection::Debit, $unit['amount'], LedgerSource::Charge, $charge->id, $occurredAt, $plan->concept());
            }

            // G1: lo que cada vivienda tenía a favor cubre su cargo nuevo.
            foreach ($toCreate as $unit) {
                $this->credit->handle($unit['id']);
            }

            return $batch;
        });

        // J2: un aviso por persona con sus cargos nuevos.
        $this->notices->chargesOfBatch($batch->id);

        return $batch;
    }
}
