<?php

declare(strict_types=1);

namespace App\Modules\Support\Enums;

/**
 * SP1 (PLT-08): la urgencia. La elige la administradora y el soporte la puede cambiar.
 */
enum TicketPriority: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';

    public function label(): string
    {
        return match ($this) {
            self::Low => __('Baja'),
            self::Normal => __('Normal'),
            self::High => __('Alta'),
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::High => 0,
            self::Normal => 1,
            self::Low => 2,
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $priority) => ['value' => $priority->value, 'label' => $priority->label()], self::cases());
    }
}
