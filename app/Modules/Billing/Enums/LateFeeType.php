<?php

declare(strict_types=1);

namespace App\Modules\Billing\Enums;

/**
 * H2: cómo se calcula una multa por mora: un monto fijo o un porcentaje de lo que falta cobrar del
 * cargo vencido (el "interés" de la referencia, aplicado una vez).
 */
enum LateFeeType: string
{
    case Fixed = 'fixed';
    case Percent = 'percent';

    public function label(): string
    {
        return match ($this) {
            self::Fixed => __('Monto fijo'),
            self::Percent => __('Porcentaje de lo adeudado'),
        };
    }
}
