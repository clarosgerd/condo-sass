<?php

declare(strict_types=1);

namespace App\Modules\Access\Enums;

/**
 * PV1 (ACC-20): qué mascota es.
 */
enum PetSpecies: string
{
    case Dog = 'dog';
    case Cat = 'cat';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Dog => __('Perro'),
            self::Cat => __('Gato'),
            self::Other => __('Otra'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $species) => ['value' => $species->value, 'label' => $species->label()], self::cases());
    }
}
