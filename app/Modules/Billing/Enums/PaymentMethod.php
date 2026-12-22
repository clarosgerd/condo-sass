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
    case Qr = 'qr';

    /**
     * G3: las que puede usar un residente al avisar que pagó (no paga en efectivo a distancia).
     *
     * @return list<self>
     */
    public static function remote(): array
    {
        return [self::Transfer, self::Deposit, self::Qr];
    }

    public function label(): string
    {
        return match ($this) {
            self::Cash => __('Efectivo'),
            self::Transfer => __('Transferencia'),
            self::Deposit => __('Depósito'),
            self::Qr => __('QR'),
        };
    }
}
