<?php

declare(strict_types=1);

namespace App\Modules\Access\Listeners;

use App\Modules\Access\Models\AuthorizedVisitor;
use App\Modules\Access\Models\RestrictedPerson;
use App\Modules\Access\Models\Visit;
use App\Modules\Access\Models\VisitInvitation;
use App\Modules\Tenancy\Events\UnitDeleting;
use Illuminate\Validation\ValidationException;

/**
 * K2, M4, N1, P1: una vivienda con visitas, personas restringidas, invitaciones o visitas frecuentes no se borra (la clave foránea también lo impide,
 * pero con un error de base en lugar de un mensaje): se desactiva.
 */
final class BlockUnitDeletionWithVisits
{
    public function handle(UnitDeleting $event): void
    {
        $hasVisits = Visit::query()->withoutGlobalScopes()
            ->where('condominium_id', $event->condominiumId)
            ->where('unit_id', $event->unitId)
            ->exists();

        if ($hasVisits) {
            throw ValidationException::withMessages([
                'unit' => __('Tiene visitas en la bitácora de portería: desactivá la unidad en lugar de borrarla.'),
            ]);
        }

        $hasRestrictions = RestrictedPerson::query()->withoutGlobalScopes()
            ->where('condominium_id', $event->condominiumId)
            ->where('unit_id', $event->unitId)
            ->exists();

        if ($hasRestrictions) {
            throw ValidationException::withMessages([
                'unit' => __('Tiene personas restringidas en portería: desactivá la unidad en lugar de borrarla.'),
            ]);
        }

        $hasInvitations = VisitInvitation::query()->withoutGlobalScopes()
            ->where('condominium_id', $event->condominiumId)
            ->where('unit_id', $event->unitId)
            ->exists();

        if ($hasInvitations) {
            throw ValidationException::withMessages([
                'unit' => __('Tiene invitaciones de visitas: desactivá la unidad en lugar de borrarla.'),
            ]);
        }

        $hasFrequent = AuthorizedVisitor::query()->withoutGlobalScopes()
            ->where('condominium_id', $event->condominiumId)
            ->where('unit_id', $event->unitId)
            ->exists();

        if ($hasFrequent) {
            throw ValidationException::withMessages([
                'unit' => __('Tiene visitas frecuentes cargadas: desactivá la unidad en lugar de borrarla.'),
            ]);
        }
    }
}
