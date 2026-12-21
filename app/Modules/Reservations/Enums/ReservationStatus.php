<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Enums;

/**
 * RS2: estados de una reserva. Pendiente y aprobada ocupan el horario; rechazada y cancelada lo liberan.
 */
enum ReservationStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    /** @return list<self> */
    public static function holding(): array
    {
        return [self::Pending, self::Approved];
    }

    public function holds(): bool
    {
        return in_array($this, self::holding(), true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pendiente'),
            self::Approved => __('Aprobada'),
            self::Rejected => __('Rechazada'),
            self::Cancelled => __('Cancelada'),
        };
    }
}
