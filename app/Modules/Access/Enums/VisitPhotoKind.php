<?php

declare(strict_types=1);

namespace App\Modules\Access\Enums;

/**
 * FV1 (ACC-16): de qué es la foto de una visita.
 */
enum VisitPhotoKind: string
{
    case Person = 'person';
    case Document = 'document';
    case Plate = 'plate';

    public function label(): string
    {
        return match ($this) {
            self::Person => __('Visitante'),
            self::Document => __('Documento'),
            self::Plate => __('Placa'),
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
