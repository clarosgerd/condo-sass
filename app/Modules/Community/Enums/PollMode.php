<?php

declare(strict_types=1);

namespace App\Modules\Community\Enums;

/**
 * VT1 (COM-03): cómo cuenta un voto. Por vivienda votan solo los propietarios; por persona, todos
 * los residentes (para encuestas).
 */
enum PollMode: string
{
    case Units = 'units';
    case Aliquot = 'aliquot';
    case People = 'people';

    public function label(): string
    {
        return match ($this) {
            self::Units => __('Una vivienda, un voto'),
            self::Aliquot => __('Por alícuota'),
            self::People => __('Una persona, un voto'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Units => __('Vota un propietario por vivienda; cada vivienda vale lo mismo.'),
            self::Aliquot => __('Vota un propietario por vivienda; cada vivienda pesa según su alícuota.'),
            self::People => __('Para encuestas: vota cada residente, propietario o inquilino.'),
        };
    }

    public function byUnit(): bool
    {
        return $this !== self::People;
    }

    /**
     * @return list<array{value: string, label: string, description: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $mode) => ['value' => $mode->value, 'label' => $mode->label(), 'description' => $mode->description()], self::cases());
    }
}
