<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Enums\ResidentRelation;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Modules\Tenancy\Support\OrganizationUsage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * VT1 (COM-03): quiénes votan en el condominio activo, para que Community no lea las tablas de
 * Tenancy. Cuentan las unidades que reciben cargos (las del plan) y sus residentes vigentes.
 *
 * - Por vivienda: cada unidad, con su alícuota y sus propietarios vigentes (los que pueden votar).
 * - Por persona: los residentes vigentes, propietarios e inquilinos.
 */
final class ListPollElectorate
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    /**
     * @return list<array{id: int, code: string, aliquot: float, owners: list<int>}>
     */
    public function handle(): array
    {
        $owners = $this->current()->where('relation', ResidentRelation::Owner)->get(['unit_id', 'user_id'])
            ->groupBy('unit_id')->map(fn ($rows) => $rows->pluck('user_id')->map(fn ($id): int => (int) $id)->unique()->values()->all());

        return array_values(Unit::query()->where('is_active', true)->whereIn('type', OrganizationUsage::BILLABLE_TYPES)
            ->orderBy('code')->get()
            ->map(fn (Unit $unit): array => [
                'id' => $unit->id,
                'code' => $unit->code,
                'aliquot' => (float) ($unit->aliquot ?? 0),
                'owners' => array_values($owners->get($unit->id, [])),
            ])->all());
    }

    /**
     * @return list<int>
     */
    public function residents(): array
    {
        return array_values($this->current()->distinct()->orderBy('user_id')->pluck('user_id')->map(fn ($id): int => (int) $id)->all());
    }

    /**
     * Las unidades en las que el usuario es propietario vigente.
     *
     * @return list<array{id: int, code: string, aliquot: float}>
     */
    public function ownedBy(int $userId): array
    {
        return array_values(array_map(
            fn (array $unit): array => ['id' => $unit['id'], 'code' => $unit['code'], 'aliquot' => $unit['aliquot']],
            array_filter($this->handle(), fn (array $unit): bool => in_array($userId, $unit['owners'], true)),
        ));
    }

    /**
     * @return Builder<UnitResident>
     */
    private function current(): Builder
    {
        $today = CarbonImmutable::now($this->condominium->handle()['timezone'])->toDateString();

        return UnitResident::query()
            ->where(fn ($current) => $current->whereNull('until')->orWhere('until', '>=', $today))
            ->whereHas('unit', fn ($unit) => $unit->where('is_active', true)->whereIn('type', OrganizationUsage::BILLABLE_TYPES));
    }
}
