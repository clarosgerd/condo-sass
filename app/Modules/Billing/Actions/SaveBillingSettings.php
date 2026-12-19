<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\BillingSettings;

/**
 * H1: guarda los ajustes de cobranza del condominio activo (por ahora, la tolerancia de mora).
 */
final class SaveBillingSettings
{
    /**
     * @param  array{delinquency_tolerance_months: int}  $data
     */
    public function handle(array $data): BillingSettings
    {
        $settings = BillingSettings::current();
        $settings->fill($data)->save();

        return $settings;
    }
}
