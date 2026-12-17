<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listeners;

use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Tenancy\Events\UnitDeleting;
use Illuminate\Validation\ValidationException;

/**
 * F1: una vivienda con movimientos en el libro no se borra (la clave foránea también lo impide,
 * pero con un error de base en lugar de un mensaje): se desactiva.
 */
final class BlockUnitDeletionWithMovements
{
    public function handle(UnitDeleting $event): void
    {
        $hasMovements = LedgerEntry::query()
            ->where('condominium_id', $event->condominiumId)
            ->where('unit_id', $event->unitId)
            ->exists();

        if ($hasMovements) {
            throw ValidationException::withMessages([
                'unit' => __('Tiene movimientos de cobranza: desactivá la unidad en lugar de borrarla.'),
            ]);
        }
    }
}
