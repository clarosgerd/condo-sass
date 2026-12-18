<?php

declare(strict_types=1);

namespace App\Modules\Community\Enums;

/**
 * I2: a quién va un comunicado.
 */
enum AnnouncementAudience: string
{
    case All = 'all';
    case Block = 'block';
    case Role = 'role';

    public function label(): string
    {
        return match ($this) {
            self::All => __('Todos'),
            self::Block => __('Un bloque'),
            self::Role => __('Un rol'),
        };
    }
}
