<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Unit;

/**
 * Datos para mostrar viviendas que otros módulos guardan por id (los cargos de cobranza, por
 * ejemplo), también las inactivas. Solo las del condominio activo: los ids de otro no aparecen.
 */
final class DescribeUnits
{
    /**
     * @param  list<int>  $ids
     * @return array<int, array{id: int, code: string, block: string|null, type_label: string, is_active: bool}>
     */
    public function handle(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $described = [];

        foreach (Unit::query()->whereKey(array_values(array_unique($ids)))->get() as $unit) {
            $described[$unit->id] = [
                'id' => $unit->id,
                'code' => $unit->code,
                'block' => $unit->block,
                'type_label' => $unit->type->label(),
                'is_active' => $unit->is_active,
            ];
        }

        return $described;
    }
}
