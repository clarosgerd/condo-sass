<?php

declare(strict_types=1);

namespace App\Modules\Access\Enums;

/**
 * LF1 (ACC-19): qué se perdió o se encontró. Un menor avisa a todo el condominio.
 */
enum LostFoundSubject: string
{
    case Pet = 'pet';
    case Child = 'child';
    case Object = 'object';

    public function label(): string
    {
        return match ($this) {
            self::Pet => __('Mascota'),
            self::Child => __('Menor'),
            self::Object => __('Objeto'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $subject) => ['value' => $subject->value, 'label' => $subject->label()], self::cases());
    }
}
