<?php

declare(strict_types=1);

namespace App\Modules\Payments\Enums;

/**
 * W2: qué se decidió con un pago en revisión.
 */
enum Resolution: string
{
    case Applied = 'applied';
    case Refund = 'refund';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Applied => __('Aplicado'),
            self::Refund => __('Por devolver'),
            self::Refunded => __('Devuelto'),
        };
    }
}
