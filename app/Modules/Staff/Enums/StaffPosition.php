<?php

declare(strict_types=1);

namespace App\Modules\Staff\Enums;

/** PE1: el puesto de una persona del personal (el principal en su ficha y el de cada asignación). */
enum StaffPosition: string
{
    case Cleaning = 'cleaning';
    case Security = 'security';
    case Maintenance = 'maintenance';
    case Gardening = 'gardening';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Cleaning => __('Limpieza'),
            self::Security => __('Guardia'),
            self::Maintenance => __('Mantenimiento'),
            self::Gardening => __('Jardinería'),
            self::Other => __('Otro'),
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $case): array => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
