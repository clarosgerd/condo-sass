<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Enums;

/**
 * J4: cómo pagó la administradora su suscripción.
 */
enum SubscriptionPaymentMethod: string
{
    case Transfer = 'transfer';
    case Deposit = 'deposit';
    case Qr = 'qr';
    case Cash = 'cash';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Transfer => __('Transferencia'),
            self::Deposit => __('Depósito'),
            self::Qr => __('QR'),
            self::Cash => __('Efectivo'),
            self::Other => __('Otro'),
        };
    }
}
