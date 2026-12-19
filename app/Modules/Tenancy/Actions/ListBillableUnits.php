<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Enums\UnitType;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Support\OrganizationUsage;

/**
 * E3: unidades del condominio activo que reciben cargos (viviendas y comerciales activas), para
 * los módulos que cobran. Es el mismo criterio con que D8 cuenta las unidades del plan.
 */
final class ListBillableUnits
{
    /**
     * @return list<array{id: int, code: string, block: string|null, type: string, type_label: string, aliquot: string|null}>
     */
    public function handle(): array
    {
        return array_values(Unit::query()
            ->where('is_active', true)
            ->whereIn('type', OrganizationUsage::BILLABLE_TYPES)
            ->orderBy('code')
            ->get()
            ->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'code' => $unit->code,
                'block' => $unit->block,
                'type' => $unit->type->value,
                'type_label' => $unit->type->label(),
                'aliquot' => $unit->aliquot,
            ])
            ->all());
    }

    /**
     * Tipos que reciben cargos, con su nombre.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function types(): array
    {
        return array_map(
            fn (string $type) => ['value' => $type, 'label' => UnitType::from($type)->label()],
            OrganizationUsage::BILLABLE_TYPES,
        );
    }
}
