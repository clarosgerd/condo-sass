<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Enums;

/**
 * RP4 (RES-08): cómo se cerró la garantía de una reserva. Entera o nada: se devuelve o se retiene toda.
 */
enum DepositOutcome: string
{
    case Returned = 'returned';
    case Kept = 'kept';

    public function label(): string
    {
        return match ($this) {
            self::Returned => __('Devuelta'),
            self::Kept => __('Retenida'),
        };
    }
}
