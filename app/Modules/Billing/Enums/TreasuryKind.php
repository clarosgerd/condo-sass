<?php

declare(strict_types=1);

namespace App\Modules\Billing\Enums;

/**
 * CJ1: una caja es la de efectivo (una por condominio) o una cuenta bancaria.
 */
enum TreasuryKind: string
{
    case Cash = 'cash';
    case Bank = 'bank';

    public function label(): string
    {
        return match ($this) {
            self::Cash => __('Efectivo'),
            self::Bank => __('Cuenta bancaria'),
        };
    }
}
