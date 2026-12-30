<?php

declare(strict_types=1);

namespace App\Modules\Access\Enums;

/**
 * AL1 (ACC-18): en qué está una alarma. Activa y en atención son las abiertas.
 */
enum AlarmStatus: string
{
    case Active = 'active';
    case Attended = 'attended';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Activa'),
            self::Attended => __('En atención'),
            self::Closed => __('Cerrada'),
            self::Cancelled => __('Cancelada'),
        };
    }

    public function isOpen(): bool
    {
        return $this === self::Active || $this === self::Attended;
    }

    /**
     * @return list<string>
     */
    public static function open(): array
    {
        return [self::Active->value, self::Attended->value];
    }
}
