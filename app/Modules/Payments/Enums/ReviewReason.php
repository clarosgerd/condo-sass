<?php

declare(strict_types=1);

namespace App\Modules\Payments\Enums;

/**
 * V3: por qué un pago que entró no se registró solo.
 */
enum ReviewReason: string
{
    case Amount = 'amount';
    case Late = 'late';
    case Unapplied = 'unapplied';

    public function label(): string
    {
        return match ($this) {
            self::Amount => __('El monto no coincide'),
            self::Late => __('Se pagó después de vencer o cancelar el QR'),
            self::Unapplied => __('No se pudo aplicar a lo que se estaba pagando'),
        };
    }
}
