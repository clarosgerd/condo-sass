<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Enums;

/**
 * R1: qué clase de problema junta una categoría: algo que hay que arreglar, o la convivencia entre
 * vecinos (ruidos, mascotas).
 */
enum CategoryKind: string
{
    case Repair = 'repair';
    case Coexistence = 'coexistence';

    public function label(): string
    {
        return match ($this) {
            self::Repair => __('Arreglo'),
            self::Coexistence => __('Convivencia'),
        };
    }
}
