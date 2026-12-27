<?php

declare(strict_types=1);

namespace App\Modules\Community\Enums;

/**
 * MT1 (COM-04): borrador (solo lo ve quien administra), convocada, cerrada (con acta) o cancelada.
 */
enum MeetingStatus: string
{
    case Draft = 'draft';
    case Called = 'called';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Borrador'),
            self::Called => __('Convocada'),
            self::Closed => __('Con acta'),
            self::Cancelled => __('Cancelada'),
        };
    }
}
