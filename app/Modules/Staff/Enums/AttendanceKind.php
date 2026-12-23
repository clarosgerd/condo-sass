<?php

declare(strict_types=1);

namespace App\Modules\Staff\Enums;

/** PE3: entrada o salida. */
enum AttendanceKind: string
{
    case In = 'in';
    case Out = 'out';

    public function label(): string
    {
        return $this === self::In ? __('Entrada') : __('Salida');
    }

    public function opposite(): self
    {
        return $this === self::In ? self::Out : self::In;
    }
}
