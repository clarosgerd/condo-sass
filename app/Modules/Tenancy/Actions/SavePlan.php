<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Plan;
use App\Shared\Money\Money;

/**
 * D8: el superadmin crea o edita un plan. El precio llega en bolivianos y se guarda en centavos.
 */
final class SavePlan
{
    /**
     * @param  array{name: string, max_units: int|null, monthly_price: string|null, is_active: bool}  $data
     */
    public function handle(Plan $plan, array $data): Plan
    {
        $plan->fill([
            'name' => trim($data['name']),
            'max_units' => $data['max_units'],
            'monthly_price' => $data['monthly_price'] === null ? null : Money::toMinor($data['monthly_price']),
            'is_active' => $data['is_active'],
        ])->save();

        return $plan;
    }
}
