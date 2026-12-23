<?php

declare(strict_types=1);

namespace App\Modules\Staff\Enums;

/** PE3: cómo se marcó una entrada o salida. */
enum AttendanceMethod: string
{
    case Gate = 'gate';
    case Self = 'self';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Gate => __('Portería'),
            self::Self => __('Desde su cuenta'),
            self::Manual => __('A mano'),
        };
    }
}
