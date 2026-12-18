<?php

declare(strict_types=1);

namespace App\Modules\Access\Enums;

/**
 * K2 (ACC-02): tipo de visita.
 */
enum VisitType: string
{
    case Person = 'person';
    case Delivery = 'delivery';
    case Provider = 'provider';

    public function label(): string
    {
        return match ($this) {
            self::Person => __('Persona'),
            self::Delivery => __('Delivery'),
            self::Provider => __('Proveedor'),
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
