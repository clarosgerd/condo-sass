<?php

declare(strict_types=1);

namespace App\Modules\Billing\Enums;

/**
 * SP6: el estado de una factura de servicio subida. Pendiente hasta que la cola la lee; leída (o
 * no se pudo leer) hasta que alguien la confirma o la descarta.
 */
enum UtilityBillStatus: string
{
    case Pending = 'pending';
    case Extracted = 'extracted';
    case Failed = 'failed';
    case Verified = 'verified';
    case Discarded = 'discarded';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Leyendo',
            self::Extracted => 'Por verificar',
            self::Failed => 'Cargar a mano',
            self::Verified => 'Cobrada',
            self::Discarded => 'Descartada',
        };
    }

    /** Se puede confirmar o descartar. */
    public function isOpen(): bool
    {
        return $this === self::Extracted || $this === self::Failed;
    }
}
