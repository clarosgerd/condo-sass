<?php

declare(strict_types=1);

namespace App\Modules\Billing\Enums;

/**
 * E3 (BIL-02): cómo se calcula lo que paga cada vivienda en una cuenta.
 */
enum RateMethod: string
{
    /** El mismo monto para cada vivienda. */
    case Fixed = 'fixed';
    /** Un total que se reparte según la alícuota de cada vivienda. */
    case Aliquot = 'aliquot';
    /** Un monto por tipo de unidad (vivienda, comercial). */
    case ByType = 'by_type';

    public function label(): string
    {
        return match ($this) {
            self::Fixed => __('Monto fijo'),
            self::Aliquot => __('Por alícuota'),
            self::ByType => __('Por tipo de unidad'),
        };
    }
}
