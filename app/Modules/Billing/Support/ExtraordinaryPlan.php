<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Enums\RateMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use Carbon\CarbonImmutable;

/**
 * @internal PL1: qué cargos crearía una cuota extraordinaria, antes de confirmar. Lo usan la vista
 * previa y la emisión, así lo que se ve es lo que se crea.
 *
 * Usa los mismos estados que ChargePlan. "Ya emitida" es que la vivienda ya tiene un cargo
 * extraordinario vigente de esa cuenta, mes y concepto (sin distinguir mayúsculas): repetir la emisión
 * solo crea los que faltan. Los ajustes por vivienda de la tarifa no se aplican: son de la cuota
 * mensual.
 */
final readonly class ExtraordinaryPlan
{
    /**
     * @param  list<array{id: int, code: string, block: string|null, type: string, type_label: string, aliquot: string|null, amount: int|null, status: string}>  $rows
     */
    private function __construct(
        public Account $account,
        public string $concept,
        public CarbonImmutable $period,
        public RateMethod $method,
        public int $amount,
        public array $rows,
    ) {}

    /**
     * @param  list<array{id: int, code: string, block: string|null, type: string, type_label: string, aliquot: string|null}>  $units  viviendas cobrables (Tenancy\Actions\ListBillableUnits)
     */
    public static function for(Account $account, string $concept, CarbonImmutable $period, RateMethod $method, int $amount, array $units): self
    {
        $period = $period->startOfMonth();

        $issued = array_flip(Charge::query()
            ->where('account_id', $account->id)
            ->where('period', $period->toDateString())
            ->where('extraordinary', true)
            ->whereRaw('lower(concept) = ?', [mb_strtolower($concept)])
            ->where('status', '!=', ChargeStatus::Void)
            ->pluck('unit_id')
            ->all());

        $rows = array_map(function (array $unit) use ($issued, $method, $amount): array {
            $share = RateCalculator::amountFor($method, $amount, null, $unit);

            return [...$unit, 'amount' => $share, 'status' => match (true) {
                isset($issued[$unit['id']]) => ChargePlan::EXISTING,
                $share === null => ChargePlan::NO_AMOUNT,
                $share === 0 => ChargePlan::EXEMPT,
                default => ChargePlan::NEW,
            }];
        }, $units);

        return new self($account, $concept, $period, $method, $amount, $rows);
    }

    /**
     * @return list<array{id: int, code: string, amount: int}>
     */
    public function toCreate(): array
    {
        $create = [];

        foreach ($this->rows as $row) {
            if ($row['status'] === ChargePlan::NEW && $row['amount'] !== null) {
                $create[] = ['id' => $row['id'], 'code' => $row['code'], 'amount' => $row['amount']];
            }
        }

        return $create;
    }

    /**
     * @return array{new: int, new_total: int, existing: int, no_amount: int, exempt: int}
     */
    public function totals(): array
    {
        $count = fn (string $status): int => count(array_filter($this->rows, fn (array $row) => $row['status'] === $status));

        return [
            'new' => $count(ChargePlan::NEW),
            'new_total' => array_sum(array_column($this->toCreate(), 'amount')),
            'existing' => $count(ChargePlan::EXISTING),
            'no_amount' => $count(ChargePlan::NO_AMOUNT),
            'exempt' => $count(ChargePlan::EXEMPT),
        ];
    }
}
