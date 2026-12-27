<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Enums\LedgerDirection;
use App\Modules\Billing\Enums\LedgerSource;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\ChargeBatch;
use App\Modules\Billing\Models\MeterReading;
use App\Modules\Billing\Support\BillingNotices;
use App\Modules\Billing\Support\ChargePeriod;
use App\Modules\Billing\Support\ConsumptionImportResult;
use App\Modules\Billing\Support\Reading;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use App\Shared\Import\Cells;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * F4 (BIL-05): carga de consumos (agua) por plantilla para una cuenta y un mes. Cada fila es una
 * vivienda con su monto, o con sus lecturas: entonces se cobra (actual − anterior) × precio.
 *
 * - Las filas válidas se importan y las que tienen errores no (reporte por fila, como C5 y E2).
 * - Los cargos son los periódicos de la cuenta en ese mes: van en un lote, con su débito en el
 *   libro, y una vivienda que ya tiene el suyo es un error (reimportar no duplica).
 * - Las lecturas se guardan aunque el consumo sea 0 (ese mes no hay cargo): la actual es la
 *   anterior del mes siguiente en la plantilla.
 */
final class ImportConsumption
{
    public function __construct(
        private readonly ListBillableUnits $units,
        private readonly DescribeActiveCondominium $condominium,
        private readonly PostLedgerEntry $ledger,
        private readonly ApplyUnitCredit $credit,
        private readonly BillingNotices $notices,
    ) {}

    /**
     * @param  list<array{row: int, values: array<string, mixed>}>  $rows
     * @param  int|null  $unitPrice  centavos por unidad de consumo (m³); hace falta para las filas con lecturas
     */
    public function handle(Account $account, CarbonImmutable $period, ?int $unitPrice, array $rows, ?int $importedBy = null): ConsumptionImportResult
    {
        $condominium = $this->condominium->handle();
        $period = $period->startOfMonth();
        ChargePeriod::ensureAllowed($period, $condominium['current_month']);

        $result = DB::transaction(function () use ($account, $period, $unitPrice, $rows, $importedBy, $condominium): ConsumptionImportResult {
            // Bloquea la cuenta, como la generación: no corren dos cargas de la misma cuenta a la vez.
            $account = Account::query()->lockForUpdate()->findOrFail($account->id);

            if (! $account->is_active || $account->type !== AccountType::Income) {
                throw ValidationException::withMessages(['account_id' => __('Solo se cargan consumos de cuentas de ingreso activas.')]);
            }

            $unitIds = [];

            foreach ($this->units->handle() as $unit) {
                $unitIds[mb_strtoupper($unit['code'])] = $unit['id'];
            }

            $charged = array_flip(Charge::query()
                ->where('account_id', $account->id)
                ->where('period', $period->toDateString())
                ->whereNotNull('charge_batch_id')
                ->where('extraordinary', false)
                ->where('status', '!=', ChargeStatus::Void)
                ->pluck('unit_id')
                ->all());

            $errors = [];
            $valid = [];
            $seen = [];

            foreach ($rows as $row) {
                $values = array_map(fn (mixed $value) => Cells::text($value), $row['values']);
                $messages = [];
                $code = $values['unit'] ?? null;
                $unitId = $code === null ? null : ($unitIds[mb_strtoupper($code)] ?? null);

                if ($code === null) {
                    $messages[] = __('Falta la unidad.');
                } elseif ($unitId === null) {
                    $messages[] = __('La unidad :code no existe o no recibe cargos.', ['code' => $code]);
                } elseif (isset($seen[$unitId])) {
                    $messages[] = __('La unidad :code ya está en la fila :row.', ['code' => $code, 'row' => $seen[$unitId]]);
                } elseif (isset($charged[$unitId])) {
                    $messages[] = __('La unidad :code ya tiene el cargo de :month.', ['code' => $code, 'month' => $period->format('m/Y')]);
                }

                $previous = Reading::parse($row['values']['previous'] ?? null);
                $current = Reading::parse($row['values']['current'] ?? null);
                $amountText = isset($values['amount']) ? str_replace(',', '.', $values['amount']) : null;
                $amount = null;

                if ($previous === false || $current === false) {
                    $messages[] = __('Las lecturas son números de hasta 3 decimales.');
                } elseif (($previous === null) !== ($current === null)) {
                    $messages[] = __('Faltan la lectura anterior o la actual.');
                } elseif ($previous !== null && $current !== null && $current < $previous) {
                    $messages[] = __('La lectura actual es menor que la anterior.');
                }

                if ($amountText !== null) {
                    if (preg_match(Money::INPUT_PATTERN, $amountText) !== 1) {
                        $messages[] = __('El monto es un número como 150 o 150.50.');
                    } else {
                        $amount = Money::toMinor($amountText);
                    }
                } elseif ($previous === null && $current === null) {
                    $messages[] = __('Poné el monto o las dos lecturas.');
                } elseif ($unitPrice === null) {
                    $messages[] = __('Para cobrar por lecturas, indicá el precio por unidad de consumo.');
                } elseif (is_int($previous) && is_int($current) && $current >= $previous) {
                    $amount = Reading::amountFor($current - $previous, $unitPrice);
                }

                if ($messages !== []) {
                    $errors[] = ['row' => $row['row'], 'values' => $values, 'messages' => $messages];

                    continue;
                }

                /** @var int $unitId */
                $seen[$unitId] = $row['row'];
                $valid[] = [
                    'unit_id' => $unitId,
                    'amount' => (int) $amount,
                    'previous' => is_int($previous) ? $previous : null,
                    'current' => is_int($current) ? $current : null,
                ];
            }

            $toCharge = array_values(array_filter($valid, fn (array $line) => $line['amount'] > 0));
            $batch = null;
            $concept = $account->name.' '.$period->format('m/Y');

            if ($toCharge !== []) {
                $batch = ChargeBatch::query()->create([
                    'account_id' => $account->id,
                    'period' => $period->toDateString(),
                    'charges_count' => count($toCharge),
                    'total' => array_sum(array_column($toCharge, 'amount')),
                    'generated_by' => $importedBy,
                ]);
            }

            $dueDate = $account->dueDateFor($period)->toDateString();
            $occurredAt = CarbonImmutable::parse($period->toDateString(), $condominium['timezone'])->utc();

            foreach ($valid as $line) {
                $charge = null;

                if ($batch !== null && $line['amount'] > 0) {
                    $charge = Charge::query()->create([
                        'charge_batch_id' => $batch->id,
                        'unit_id' => $line['unit_id'],
                        'account_id' => $account->id,
                        'period' => $period->toDateString(),
                        'concept' => $concept,
                        'amount' => $line['amount'],
                        'due_date' => $dueDate,
                    ]);
                    $this->ledger->handle($line['unit_id'], $account, LedgerDirection::Debit, $line['amount'], LedgerSource::Charge, $charge->id, $occurredAt, $concept);
                }

                if ($line['previous'] !== null && $line['current'] !== null) {
                    $reading = MeterReading::query()->firstOrNew([
                        'account_id' => $account->id,
                        'unit_id' => $line['unit_id'],
                        'period' => $period->toDateString(),
                    ]);
                    $reading->fill([
                        'previous' => Reading::format($line['previous']),
                        'current' => Reading::format($line['current']),
                        'charge_id' => $charge === null ? $reading->charge_id : $charge->id,
                    ]);
                    $reading->setRelation('account', $account);
                    $reading->save();
                }
            }

            // G1: lo que cada vivienda tenía a favor cubre su cargo nuevo.
            foreach ($toCharge as $line) {
                $this->credit->handle($line['unit_id']);
            }

            return new ConsumptionImportResult(
                charges: count($toCharge),
                total: array_sum(array_column($toCharge, 'amount')),
                withoutConsumption: count($valid) - count($toCharge),
                errors: $errors,
                batchId: $batch?->id,
            );
        });

        // J2: un aviso por persona con sus cargos nuevos.
        if ($result->batchId !== null) {
            $this->notices->chargesOfBatch($result->batchId);
        }

        return $result;
    }
}
