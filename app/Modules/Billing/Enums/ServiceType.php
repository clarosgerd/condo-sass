<?php

declare(strict_types=1);

namespace App\Modules\Billing\Enums;

/**
 * SP5 (doc 22): el servicio que cobra una cuenta de ingreso (plan Profesional). "Otro" es cualquier
 * servicio que la administradora quiera cobrar por vivienda, como internet o cable.
 */
enum ServiceType: string
{
    case Electricity = 'electricity';
    case Water = 'water';
    case Gas = 'gas';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Electricity => __('Luz'),
            self::Water => __('Agua'),
            self::Gas => __('Gas'),
            self::Other => __('Otro servicio'),
        };
    }

    /** La unidad del consumo, como se muestra. Otro servicio no tiene. */
    public function unit(): ?string
    {
        return match ($this) {
            self::Electricity => 'kWh',
            self::Water, self::Gas => 'm³',
            self::Other => null,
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
