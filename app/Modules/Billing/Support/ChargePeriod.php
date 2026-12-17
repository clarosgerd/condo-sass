<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * @internal F2, F4: los cargos periódicos se crean hasta el mes que viene (en la zona del condominio).
 */
final class ChargePeriod
{
    public static function ensureAllowed(CarbonImmutable $period, CarbonImmutable $currentMonth): void
    {
        if ($period->startOfMonth()->greaterThan($currentMonth->addMonth())) {
            throw ValidationException::withMessages(['period' => __('Se pueden generar cargos hasta el mes que viene.')]);
        }
    }
}
