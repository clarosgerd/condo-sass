<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Unit;
use Illuminate\Validation\ValidationException;

/**
 * C3: borra una vivienda cargada por error. No borra la unidad "Administración" ni una vivienda
 * con residentes: esa se desactiva. Cuando exista la cobranza, tampoco una con cargos.
 */
final class DeleteUnit
{
    public function handle(Unit $unit): void
    {
        if ($unit->isAdministration()) {
            throw ValidationException::withMessages(['unit' => __('La unidad Administración no se puede borrar.')]);
        }

        if ($unit->residents()->exists()) {
            throw ValidationException::withMessages([
                'unit' => __('Tiene residentes: quitalos primero o desactivá la unidad.'),
            ]);
        }

        $unit->delete();
    }
}
