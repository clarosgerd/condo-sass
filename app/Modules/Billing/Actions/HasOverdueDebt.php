<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Models\Charge;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;

/**
 * RP2: si una vivienda tiene algo vencido sin pagar hoy, en el día del condominio (el mismo criterio que
 * el estado de deudas). Lo usan las reservas: con deuda vencida no se reservan áreas que se cobran.
 */
final class HasOverdueDebt
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    public function handle(int $unitId): bool
    {
        return $this->overdueUnits([$unitId]) !== [];
    }

    /**
     * De estas viviendas, las que tienen algo vencido.
     *
     * @param  list<int>  $unitIds
     * @return list<int>
     */
    public function overdueUnits(array $unitIds): array
    {
        if ($unitIds === []) {
            return [];
        }

        $today = CarbonImmutable::now($this->condominium->handle()['timezone'])->toDateString();

        return array_values(Charge::query()
            ->whereIn('unit_id', $unitIds)
            ->whereIn('status', [ChargeStatus::Pending, ChargeStatus::Partial])
            ->where('due_date', '<', $today)
            ->distinct()
            ->orderBy('unit_id')
            ->pluck('unit_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all());
    }
}
