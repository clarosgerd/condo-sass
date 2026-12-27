<?php

declare(strict_types=1);

namespace App\Modules\Support\Enums;

/**
 * SP1 (PLT-08): abierto (nadie lo tomó), en curso (el soporte respondió o lo está viendo) y resuelto. Si
 * la administradora escribe en uno resuelto, se vuelve a abrir.
 */
enum TicketStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('Abierto'),
            self::InProgress => __('En curso'),
            self::Resolved => __('Resuelto'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $status) => ['value' => $status->value, 'label' => $status->label()], self::cases());
    }
}
