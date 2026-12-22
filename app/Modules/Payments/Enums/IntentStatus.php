<?php

declare(strict_types=1);

namespace App\Modules\Payments\Enums;

/**
 * V1: estado de un cobro por QR. `Mismatch` es dinero que entró y necesita que alguien decida.
 */
enum IntentStatus: string
{
    case Created = 'created';
    case Pending = 'pending';
    case Paid = 'paid';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    case Mismatch = 'mismatch';

    /** El dinero ya entró y quedó registrado: un aviso más no cambia nada. */
    public function isSettled(): bool
    {
        return $this === self::Paid || $this === self::Mismatch;
    }

    public function isOpen(): bool
    {
        return $this === self::Created || $this === self::Pending;
    }

    public function label(): string
    {
        return match ($this) {
            self::Created => __('Generando'),
            self::Pending => __('Pendiente'),
            self::Paid => __('Pagado'),
            self::Expired => __('Vencido'),
            self::Cancelled => __('Cancelado'),
            self::Mismatch => __('En revisión'),
        };
    }
}
