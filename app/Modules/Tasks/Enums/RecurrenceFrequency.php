<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Enums;

/** RC1 (TAR-12): cada cuánto se repite una tarea recurrente. */
enum RecurrenceFrequency: string
{
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';

    public function label(): string
    {
        return match ($this) {
            self::Daily => __('Diaria'),
            self::Weekly => __('Semanal'),
            self::Monthly => __('Mensual'),
        };
    }
}
