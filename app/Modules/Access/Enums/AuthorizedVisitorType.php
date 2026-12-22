<?php

declare(strict_types=1);

namespace App\Modules\Access\Enums;

/**
 * P1 (ACC-11): por qué viene seguido.
 */
enum AuthorizedVisitorType: string
{
    case Domestic = 'domestic';
    case Frequent = 'frequent';

    public function label(): string
    {
        return match ($this) {
            self::Domestic => __('Personal doméstico'),
            self::Frequent => __('Visita frecuente'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $type) => ['value' => $type->value, 'label' => $type->label()], self::cases());
    }
}
