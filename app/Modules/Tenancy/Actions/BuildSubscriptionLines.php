<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\SubscriptionChargeLine;
use App\Modules\Tenancy\Support\OrganizationUsage;
use App\Modules\Tenancy\Support\UsageRate;
use App\Shared\Platform\UsageBase;
use Carbon\CarbonImmutable;

/**
 * PL2 (doc 21) y SP2 (doc 22): las líneas del cobro mensual de una administradora.
 *
 * - La suscripción del plan del mes, si tiene precio.
 * - Por cada condominio suyo:
 *   - sus viviendas facturables de hoy por el precio por vivienda del plan, si tiene;
 *   - el uso: un porcentaje (1 % a 3 %) de lo que recaudó el mes anterior (mes vencido: el 1.º del mes
 *     todavía no se cobró nada del mes). El porcentaje es el de la administradora o, si no tiene uno
 *     propio, el de su plan.
 * - Un condominio sin viviendas o sin nada recaudado no lleva esa línea.
 * - El plan Demo no se cobra: no lleva líneas.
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

        if ($plan?->is_demo) {
            return [];
        }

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

        $unitPrice = (int) ($plan->unit_price ?? 0);
        $rate = $organization->usage_rate ?? $plan->usage_rate ?? 0;
        $usagePeriod = $period->subMonth();
        $condominiums = Condominium::query()->where('organization_id', $organization->id)->orderBy('name')->get(['id', 'name']);
        $units = $unitPrice > 0 ? OrganizationUsage::billableUnitsByCondominium($organization->id) : [];
        $bases = $rate > 0 ? $this->usage->forPeriod(array_values(array_map('intval', $condominiums->modelKeys())), $usagePeriod) : [];

        foreach ($condominiums as $condominium) {
            $count = $units[$condominium->id] ?? 0;

            if ($count > 0) {
                $lines[] = [
                    'kind' => SubscriptionChargeLine::UNITS,
                    'description' => __('Viviendas de :condominium', ['condominium' => $condominium->name]),
                    'source_condominium_id' => $condominium->id,
                    'usage_period' => null,
                    'units' => $count,
                    'base' => $unitPrice,
                    'rate' => null,
                    'amount' => $count * $unitPrice,
                ];
            }

            $base = $bases[$condominium->id] ?? null;
            $amount = $base === null ? 0 : UsageRate::apply($base['base'], $rate);

            if ($base === null || $amount === 0) {
                continue;
            }

            $lines[] = [
                'kind' => SubscriptionChargeLine::USAGE,
                'description' => __('Recaudado de :condominium, :month', ['condominium' => $condominium->name, 'month' => $usagePeriod->format('m/Y')]),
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
