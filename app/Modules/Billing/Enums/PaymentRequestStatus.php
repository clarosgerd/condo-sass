<?php

declare(strict_types=1);

namespace App\Modules\Billing\Enums;

/**
 * G3: estado de una solicitud de pago. Nace pendiente; la administración la aprueba (se crea el
 * abono) o la rechaza con motivo. No vuelve a pendiente.
 */
enum PaymentRequestStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pendiente'),
            self::Approved => __('Aprobada'),
            self::Rejected => __('Rechazada'),
        };
    }
}
