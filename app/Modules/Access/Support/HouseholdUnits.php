<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use App\Models\User;
use App\Modules\Access\Models\UnitPet;
use App\Modules\Tenancy\Actions\ListActiveUnits;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * PV1 (ACC-20): a qué viviendas puede cargarle mascotas y vehículos cada uno: la administración, a
 * cualquiera activa; un residente, a las suyas.
 */
final class HouseholdUnits
{
    public function __construct(
        private readonly ListResidentUnits $resident,
        private readonly ListActiveUnits $active,
    ) {}

    /**
     * @return list<array{id: int, code: string}>
     */
    public function assignable(User $user): array
    {
        $units = Gate::forUser($user)->allows('manageAll', UnitPet::class) ? $this->active->handle() : $this->resident->handle($user->id);

        return array_map(fn (array $unit): array => ['id' => $unit['id'], 'code' => $unit['code']], $units);
    }

    /** La vivienda elegida, si puede cargarle; si tiene una sola, esa. */
    public function check(User $user, ?int $unitId): int
    {
        $ids = array_column($this->assignable($user), 'id');

        if ($ids === []) {
            throw ValidationException::withMessages(['unit_id' => __('No figurás en ninguna vivienda.')]);
        }

        $unitId ??= count($ids) === 1 ? $ids[0] : null;

        if ($unitId === null) {
            throw ValidationException::withMessages(['unit_id' => __('Elegí la vivienda.')]);
        }

        if (! in_array($unitId, $ids, true)) {
            throw ValidationException::withMessages(['unit_id' => __('No podés cargar en esa vivienda.')]);
        }

        return $unitId;
    }
}
