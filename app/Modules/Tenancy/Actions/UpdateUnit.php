<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Enums\UnitType;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Support\UnitData;

/**
 * C3: edición de una vivienda. La unidad "Administración" conserva su tipo y sigue activa; ninguna
 * otra pasa a ser de ese tipo.
 */
final class UpdateUnit
{
    /**
     * @param  array{code: string, block?: string|null, floor?: string|null, type?: string, aliquot?: string|float|int|null, area_m2?: string|float|int|null, is_active?: bool}  $data
     */
    public function handle(Unit $unit, array $data): Unit
    {
        $attributes = UnitData::from([...$data, 'type' => $data['type'] ?? $unit->type->value]);

        if ($unit->isAdministration()) {
            $attributes['type'] = UnitType::Administration;
            $attributes['is_active'] = true;
        } elseif ($attributes['type'] === UnitType::Administration) {
            $attributes['type'] = $unit->type;
        }

        $unit->fill($attributes)->save();

        return $unit;
    }
}
