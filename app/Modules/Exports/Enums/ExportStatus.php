<?php

declare(strict_types=1);

namespace App\Modules\Exports\Enums;

/**
 * J1: en qué está una exportación de la cola.
 */
enum ExportStatus: string
{
    case Pending = 'pending';
    case Done = 'done';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Preparando'),
            self::Done => __('Lista'),
            self::Failed => __('Falló'),
        };
    }
}
