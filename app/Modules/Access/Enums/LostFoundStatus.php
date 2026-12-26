<?php

declare(strict_types=1);

namespace App\Modules\Access\Enums;

/**
 * LF1 (ACC-19): en qué está un aviso de perdidos y encontrados.
 */
enum LostFoundStatus: string
{
    case Open = 'open';
    case Resolved = 'resolved';
    case Removed = 'removed';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('Publicado'),
            self::Resolved => __('Resuelto'),
            self::Removed => __('Sacado'),
        };
    }
}
