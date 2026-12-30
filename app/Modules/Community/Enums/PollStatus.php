<?php

declare(strict_types=1);

namespace App\Modules\Community\Enums;

/**
 * VT1 (COM-03): borrador (solo lo ve quien administra), abierta, cerrada (con resultado) o cancelada.
 */
enum PollStatus: string
{
    case Draft = 'draft';
    case Open = 'open';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Borrador'),
            self::Open => __('Abierta'),
            self::Closed => __('Cerrada'),
            self::Cancelled => __('Cancelada'),
        };
    }
}
