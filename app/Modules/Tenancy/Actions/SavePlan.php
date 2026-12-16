<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Plan;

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
            'monthly_price' => $data['monthly_price'] === null ? null : self::toMinor($data['monthly_price']),
            'is_active' => $data['is_active'],
        ])->save();

        return $plan;
    }

    /** "1250.5" → 125050, sin pasar por float. */
    private static function toMinor(string $amount): int
    {
        [$whole, $cents] = array_pad(explode('.', $amount, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad(substr($cents, 0, 2), 2, '0');
    }
}
