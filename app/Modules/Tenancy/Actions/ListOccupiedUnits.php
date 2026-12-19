<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Enums\ResidentRelation;
use App\Modules\Tenancy\Models\UnitResident;
use Carbon\CarbonImmutable;

/**
 * Q2: las unidades donde vive hoy el usuario y desde cuándo, para mostrarle lo que pasó ahí sin
 * mostrarle lo de quien vivió antes. Mismo criterio que ListUnitOccupants: en una unidad alquilada el
 * propietario no vive; cuando el inquilino se va, cuenta desde el día siguiente.
 *
 * Sin fecha "desde", cuenta desde el día en que se lo cargó.
 */
final class ListOccupiedUnits
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    /**
     * @return list<array{id: int, since: CarbonImmutable}> since: el instante (UTC) desde el que cuenta
     */
    public function handle(int $userId): array
    {
        $timezone = $this->condominium->handle()['timezone'];
        $today = CarbonImmutable::now($timezone)->toDateString();

        $mine = UnitResident::query()->where('user_id', $userId)
            ->where(fn ($current) => $current->whereNull('until')->orWhere('until', '>=', $today))
            ->whereHas('unit', fn ($unit) => $unit->where('is_active', true))
            ->orderBy('unit_id')->get();

        $tenants = UnitResident::query()
            ->whereIn('unit_id', $mine->where('relation', ResidentRelation::Owner)->pluck('unit_id'))
            ->where('relation', ResidentRelation::Tenant)
            ->get()->groupBy('unit_id');

        $units = [];

        foreach ($mine as $resident) {
            $since = $resident->since?->toDateString()
                ?? CarbonImmutable::parse($resident->created_at)->setTimezone($timezone)->toDateString();

            if ($resident->relation === ResidentRelation::Owner) {
                foreach ($tenants->get($resident->unit_id, []) as $tenant) {
                    $until = $tenant->until?->toDateString();

                    if ($until === null || $until >= $today) {
                        continue 2;
                    }

                    $since = max($since, CarbonImmutable::parse($until)->addDay()->toDateString());
                }
            }

            $units[] = ['id' => $resident->unit_id, 'since' => CarbonImmutable::parse($since, $timezone)->startOfDay()->utc()];
        }

        return $units;
    }
}
