<?php

declare(strict_types=1);

namespace App\Modules\Billing\Enums;

/**
 * F2: estado de un cargo. Nace pendiente; los abonos (G1) lo pasan a parcial o pagado; la anulación
 * (F3) lo deja anulado, visible y con su asiento revertido.
 */
enum ChargeStatus: string
{
    case Pending = 'pending';
    case Partial = 'partial';
    case Paid = 'paid';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pendiente'),
            self::Partial => __('Parcial'),
            self::Paid => __('Pagado'),
            self::Void => __('Anulado'),
        };
    }
}
