<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Unit;

/**
 * K2: las unidades activas del condominio activo, de cualquier tipo (también "Administración"),
 * con el nombre del residente principal, para elegir a quién va una visita ("A-101 · Rojas").
 */
final class ListActiveUnits
{
    /**
     * @return list<array{id: int, code: string, resident: string|null}>
     */
    public function handle(): array
    {
        return array_values(Unit::query()
            ->where('is_active', true)
            ->with(['residents' => fn ($query) => $query
                ->where(fn ($current) => $current->whereNull('until')->orWhere('until', '>=', now()->toDateString()))
                ->orderByDesc('is_primary')->orderBy('id')
                ->with('user:id,name')])
            ->orderBy('code')
            ->get()
            ->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'code' => $unit->code,
                'resident' => $unit->residents->first()?->user->name,
            ])
            ->all());
    }
}
