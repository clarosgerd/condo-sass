<?php

declare(strict_types=1);

namespace App\Modules\Access\Enums;

/**
 * PV1 (ACC-20): qué vehículo es.
 */
enum VehicleKind: string
{
    case Car = 'car';
    case Motorcycle = 'motorcycle';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Car => __('Auto'),
            self::Motorcycle => __('Moto'),
            self::Other => __('Otro'),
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
