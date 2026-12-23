<?php

declare(strict_types=1);

namespace App\Modules\Staff\Enums;

/** PE2: por qué falta una persona del personal. */
enum StaffAbsenceKind: string
{
    case Leave = 'leave';
    case Vacation = 'vacation';
    case Sick = 'sick';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Leave => __('Permiso'),
            self::Vacation => __('Vacaciones'),
            self::Sick => __('Baja médica'),
            self::Other => __('Otro'),
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $case): array => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
