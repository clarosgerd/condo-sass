<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Events\UnitDeleting;
use App\Modules\Tenancy\Models\Unit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * C3: borra una vivienda cargada por error. No borra la unidad "Administración" ni una vivienda
 * con residentes: esa se desactiva. Los otros módulos pueden impedirlo al escuchar UnitDeleting (la
 * cobranza no deja borrar una vivienda con movimientos en el libro).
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

        DB::transaction(function () use ($unit): void {
            UnitDeleting::dispatch($unit->condominium_id, $unit->id);

            $unit->delete();
        });
    }
}
