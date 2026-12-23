<?php

declare(strict_types=1);

namespace App\Modules\Billing\Enums;

/** RE4: estado de la rendición de cuentas de un mes. */
enum MonthlyReportStatus: string
{
    case Draft = 'draft';
    case Closed = 'closed';
    case Observed = 'observed';
    case Approved = 'approved';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Borrador'),
            self::Closed => __('Esperando aprobación'),
            self::Observed => __('Observada'),
            self::Approved => __('Aprobada'),
        };
    }

    /** Si los números quedaron fijos (cerrada o aprobada). */
    public function isLocked(): bool
    {
        return $this === self::Closed || $this === self::Approved;
    }

    /** Si la administración todavía la puede cambiar. */
    public function isEditable(): bool
    {
        return $this === self::Draft || $this === self::Observed;
    }
}
