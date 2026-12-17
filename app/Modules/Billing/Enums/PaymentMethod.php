<?php

declare(strict_types=1);

namespace App\Modules\Billing\Enums;

/**
 * G1: cómo pagó la vivienda.
 */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Transfer = 'transfer';
    case Deposit = 'deposit';

    public function label(): string
    {
        return match ($this) {
            self::Cash => __('Efectivo'),
            self::Transfer => __('Transferencia'),
            self::Deposit => __('Depósito'),
        };
    }
}
