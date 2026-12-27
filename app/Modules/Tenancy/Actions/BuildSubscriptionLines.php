<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\SubscriptionChargeLine;
use App\Modules\Tenancy\Support\UsageRate;
use App\Shared\Platform\UsageBase;
use Carbon\CarbonImmutable;

/**
 * PL2 (doc 21): las líneas del cobro mensual de una administradora.
 *
 * - El plan del mes, si tiene precio.
 * - El uso: por cada condominio suyo, un porcentaje de la cuota ordinaria que emitió el mes anterior
 *   (mes vencido: el 1.º del mes la cuota del mes todavía puede no estar emitida). El porcentaje es el
 *   de la administradora o, si no tiene uno propio, el de su plan. Un condominio sin cuota emitida, o
 *   cuyo uso da 0, no lleva línea.
 *
 * Solo calcula: no guarda nada.
 */
final class BuildSubscriptionLines
{
    public function __construct(private readonly UsageBase $usage) {}

    /**
     * @return list<array{kind: string, description: string, source_condominium_id: int|null, usage_period: string|null, units: int|null, base: int|null, rate: int|null, amount: int}>
     */
    public function handle(Organization $organization, CarbonImmutable $period): array
    {
        $period = $period->startOfMonth();
        $plan = $organization->planFor($period);
        $lines = [];

        if ($plan !== null && (int) $plan->monthly_price > 0) {
            $lines[] = [
                'kind' => SubscriptionChargeLine::PLAN,
                'description' => __('Plan :name', ['name' => $plan->name]),
                'source_condominium_id' => null,
                'usage_period' => null,
                'units' => null,
                'base' => null,
                'rate' => null,
                'amount' => (int) $plan->monthly_price,
            ];
        }

        $rate = $organization->usage_rate ?? $plan->usage_rate ?? 0;

        if ($rate === 0) {
            return $lines;
        }

        $usagePeriod = $period->subMonth();
        $condominiums = Condominium::query()->where('organization_id', $organization->id)->orderBy('name')->get(['id', 'name']);
        $bases = $this->usage->forPeriod(array_values(array_map('intval', $condominiums->modelKeys())), $usagePeriod);

        foreach ($condominiums as $condominium) {
            $base = $bases[$condominium->id] ?? null;
            $amount = $base === null ? 0 : UsageRate::apply($base['base'], $rate);

            if ($base === null || $amount === 0) {
                continue;
            }

            $lines[] = [
                'kind' => SubscriptionChargeLine::USAGE,
                'description' => __('Uso de :condominium, :month', ['condominium' => $condominium->name, 'month' => $usagePeriod->format('m/Y')]),
                'source_condominium_id' => $condominium->id,
                'usage_period' => $usagePeriod->toDateString(),
                'units' => $base['units'],
                'base' => $base['base'],
                'rate' => $rate,
                'amount' => $amount,
            ];
        }

        return $lines;
    }
}
