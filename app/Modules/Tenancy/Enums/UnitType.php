<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Enums;

enum UnitType: string
{
    case Dwelling = 'dwelling';
    case Administration = 'administration';
    case Common = 'common';
    case Commercial = 'commercial';

    public function label(): string
    {
        return match ($this) {
            self::Dwelling => __('Vivienda'),
            self::Administration => __('Administración'),
            self::Common => __('Área común'),
            self::Commercial => __('Comercial'),
        };
    }

    /**
     * Tipos que se pueden elegir: la unidad "Administración" la crea el sistema, una por condominio.
     *
     * @return list<self>
     */
    public static function selectable(): array
    {
        return [self::Dwelling, self::Common, self::Commercial];
    }
}
