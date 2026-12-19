<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Unit;

/**
 * Datos para mostrar viviendas que otros módulos guardan por id (los cargos de cobranza, por
 * ejemplo), también las inactivas. Solo las del condominio activo: los ids de otro no aparecen.
 *
 * billing_contact es el nombre de quien paga (G2, para el recibo): el residente marcado como
 * contacto de cobranza, o el principal si no hay; null si la vivienda no tiene residentes vigentes.
 */
final class DescribeUnits
{
    /**
     * @param  list<int>  $ids
     * @return array<int, array{id: int, code: string, block: string|null, type_label: string, is_active: bool, billing_contact: string|null}>
     */
    public function handle(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $described = [];

        $units = Unit::query()->whereKey(array_values(array_unique($ids)))
            ->with(['residents' => fn ($query) => $query
                ->where(fn ($current) => $current->whereNull('until')->orWhere('until', '>=', now()->toDateString()))
                ->orderByDesc('is_billing_contact')->orderByDesc('is_primary')->orderBy('id')
                ->with('user:id,name')])
            ->get();

        foreach ($units as $unit) {
            $described[$unit->id] = [
                'id' => $unit->id,
                'code' => $unit->code,
                'block' => $unit->block,
                'type_label' => $unit->type->label(),
                'is_active' => $unit->is_active,
                'billing_contact' => $unit->residents->first()?->user->name,
            ];
        }

        return $described;
    }
}
