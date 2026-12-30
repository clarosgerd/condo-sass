<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Plan;
use App\Shared\Money\Money;

/**
 * D8: el superadmin crea o edita un plan. El precio llega en bolivianos y se guarda en centavos.
 * PL2/SP1: el porcentaje de lo recaudado llega en puntos básicos, de 100 a 300 (1 % a 3 %). El precio
 * por vivienda también llega en bolivianos. La marca de Demo no se edita: la pone la migración.
 */
final class SavePlan
{
    /**
     * @param  array{name: string, max_units: int|null, min_units?: int|null, monthly_price: string|null, unit_price?: string|null, features?: list<string>, is_active: bool, usage_rate?: int|null}  $data
     */
    public function handle(Plan $plan, array $data): Plan
    {
        $plan->fill([
            'name' => trim($data['name']),
            'max_units' => $data['max_units'],
            'min_units' => $data['min_units'] ?? $plan->min_units,
            'monthly_price' => $data['monthly_price'] === null ? null : Money::toMinor($data['monthly_price']),
            'unit_price' => array_key_exists('unit_price', $data) ? ($data['unit_price'] === null ? null : Money::toMinor($data['unit_price'])) : $plan->unit_price,
            'features' => $data['features'] ?? $plan->features,
            'is_active' => $data['is_active'],
            'usage_rate' => $data['usage_rate'] ?? $plan->usage_rate,
        ])->save();

        return $plan;
    }
}
