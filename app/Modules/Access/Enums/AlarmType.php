<?php

declare(strict_types=1);

namespace App\Modules\Access\Enums;

/**
 * AL1 (ACC-18): qué pasa, para que portería sepa con qué ir.
 */
enum AlarmType: string
{
    case Security = 'security';
    case Medical = 'medical';
    case Fire = 'fire';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Security => __('Inseguridad'),
            self::Medical => __('Emergencia médica'),
            self::Fire => __('Incendio'),
            self::Other => __('Otra emergencia'),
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
