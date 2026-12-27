<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\AccountRate;
use App\Modules\Billing\Models\Charge;
use Carbon\CarbonImmutable;

/**
 * @internal F2: qué cargos se generarían para una cuenta y un período, antes de confirmar. Lo usan
 * la vista previa y la generación, así lo que se ve es lo que se crea.
 *
 * Cada vivienda cobrable queda en un estado:
 * - new: se le crea el cargo.
 * - existing: ya tiene un cargo periódico vigente de esa cuenta y período (no se duplica).
 * - no_amount: la tarifa no le da monto (sin alícuota, o sin monto para su tipo).
 * - exempt: la tarifa o un ajuste le da 0.
 */
final readonly class ChargePlan
{
    public const string NEW = 'new';

    public const string EXISTING = 'existing';

    public const string NO_AMOUNT = 'no_amount';

    public const string EXEMPT = 'exempt';

    /**
     * @param  list<array{id: int, code: string, block: string|null, type: string, type_label: string, aliquot: string|null, amount: int|null, override: int|null, status: string}>  $rows
     */
    private function __construct(
        public Account $account,
        public CarbonImmutable $period,
        public ?AccountRate $rate,
        public array $rows,
    ) {}

    /**
     * @param  list<array{id: int, code: string, block: string|null, type: string, type_label: string, aliquot: string|null}>  $units  viviendas cobrables (Tenancy\Actions\ListBillableUnits)
     */
    public static function for(Account $account, CarbonImmutable $period, array $units): self
    {
        $period = $period->startOfMonth();
        $rate = RateSchedule::inEffect($account, $period);

        $charged = array_flip(Charge::query()
            ->where('account_id', $account->id)
            ->where('period', $period->toDateString())
            ->whereNotNull('charge_batch_id')
            ->where('extraordinary', false)
            ->where('status', '!=', ChargeStatus::Void)
            ->pluck('unit_id')
            ->all());

        $rows = array_map(fn (array $row): array => [
            'id' => $row['id'],
            'code' => $row['code'],
            'block' => $row['block'],
            'type' => $row['type'],
            'type_label' => $row['type_label'],
            'aliquot' => $row['aliquot'],
            'amount' => $row['amount'],
            'override' => $row['override'],
            'status' => match (true) {
                isset($charged[$row['id']]) => self::EXISTING,
                $row['amount'] === null => self::NO_AMOUNT,
                $row['amount'] === 0 => self::EXEMPT,
                default => self::NEW,
            },
        ], RateSchedule::rows($rate, $units));

        return new self($account, $period, $rate, $rows);
    }

    /**
     * Las viviendas a las que se les crea el cargo, con su monto.
     *
     * @return list<array{id: int, code: string, amount: int}>
     */
    public function toCreate(): array
    {
        $create = [];

        foreach ($this->rows as $row) {
            if ($row['status'] === self::NEW && $row['amount'] !== null) {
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
            'new' => $count(self::NEW),
            'new_total' => array_sum(array_column($this->toCreate(), 'amount')),
            'existing' => $count(self::EXISTING),
            'no_amount' => $count(self::NO_AMOUNT),
            'exempt' => $count(self::EXEMPT),
        ];
    }

    public function concept(): string
    {
        return $this->account->name.' '.$this->period->format('m/Y');
    }
}
