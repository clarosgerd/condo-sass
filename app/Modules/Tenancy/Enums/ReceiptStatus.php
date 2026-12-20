<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Enums;

/**
 * X3: en qué quedó un comprobante de pago del plan.
 */
enum ReceiptStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Por revisar'),
            self::Approved => __('Aprobado'),
            self::Rejected => __('Rechazado'),
        };
    }
}
