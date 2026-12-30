<?php

declare(strict_types=1);

namespace App\Modules\Access\Enums;

/**
 * LF1 (ACC-19): si alguien busca algo suyo o encontró algo ajeno.
 */
enum LostFoundKind: string
{
    case Lost = 'lost';
    case Found = 'found';

    public function label(): string
    {
        return match ($this) {
            self::Lost => __('Se perdió'),
            self::Found => __('Se encontró'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $kind) => ['value' => $kind->value, 'label' => $kind->label()], self::cases());
    }
}
