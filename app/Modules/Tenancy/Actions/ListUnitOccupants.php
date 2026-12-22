<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Enums\ResidentRelation;
use App\Modules\Tenancy\Models\UnitResident;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Q1: quiénes viven hoy en una unidad activa del condominio activo, para avisarles que llegó alguien.
 * Si está alquilada (tiene inquilino vigente), el propietario no cuenta: no vive ahí y no tiene por
 * qué ver las visitas del inquilino.
 */
final class ListUnitOccupants
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    /**
     * @return Collection<int, User>
     */
    public function handle(int $unitId): Collection
    {
        $today = CarbonImmutable::now($this->condominium->handle()['timezone'])->toDateString();
        $residents = UnitResident::query()->where('unit_id', $unitId)
            ->where(fn ($current) => $current->whereNull('until')->orWhere('until', '>=', $today))
            ->whereHas('unit', fn ($unit) => $unit->where('is_active', true))
            ->with('user')->orderBy('id')->get();
        $rented = $residents->contains(fn (UnitResident $resident) => $resident->relation === ResidentRelation::Tenant);

        return $residents
            ->reject(fn (UnitResident $resident) => $rented && $resident->relation === ResidentRelation::Owner)
            ->map(fn (UnitResident $resident) => $resident->user)
            ->unique('id')->values()->toBase();
    }
}
