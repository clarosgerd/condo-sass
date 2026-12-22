<?php

declare(strict_types=1);

namespace App\Modules\Billing\Enums;

/**
 * EG1: cómo se pagó un egreso. A diferencia de los abonos, incluye el cheque.
 */
enum ExpenseMethod: string
{
    case Cash = 'cash';
    case Transfer = 'transfer';
    case Check = 'check';
    case Qr = 'qr';

    public function label(): string
    {
        return match ($this) {
            self::Cash => __('Efectivo'),
            self::Transfer => __('Transferencia'),
            self::Check => __('Cheque'),
            self::Qr => __('QR'),
        };
    }
}
