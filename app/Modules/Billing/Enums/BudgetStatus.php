<?php

declare(strict_types=1);

namespace App\Modules\Billing\Enums;

/** PR1: el estado de una versión del presupuesto anual. */
enum BudgetStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Observed = 'observed';
    case Approved = 'approved';
    case Superseded = 'superseded';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Borrador'),
            self::Submitted => __('Esperando aprobación'),
            self::Observed => __('Observado'),
            self::Approved => __('Aprobado'),
            self::Superseded => __('Reemplazado'),
        };
    }

    /** La administración lo puede cambiar. */
    public function isEditable(): bool
    {
        return $this === self::Draft || $this === self::Observed;
    }

    /** Borrador, enviado u observado: la versión en curso del año (una sola). */
    public function isOpen(): bool
    {
        return $this->isEditable() || $this === self::Submitted;
    }
}
