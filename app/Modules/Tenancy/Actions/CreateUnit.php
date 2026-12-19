<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Enums\UnitType;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Support\UnitData;

/**
 * C3: alta de una vivienda en el condominio activo. No crea unidades "Administración": esa la crea
 * el sistema, una por condominio.
 */
final class CreateUnit
{
    /**
     * @param  array{code: string, block?: string|null, floor?: string|null, type: string, aliquot?: string|float|int|null, area_m2?: string|float|int|null, is_active?: bool}  $data
     */
    public function handle(array $data): Unit
    {
        $attributes = UnitData::from($data);

        if ($attributes['type'] === UnitType::Administration) {
            $attributes['type'] = UnitType::Dwelling;
        }

        return Unit::query()->create($attributes);
    }
}
