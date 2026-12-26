<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Models\User;
use App\Modules\Access\Enums\VehicleKind;
use App\Modules\Access\Models\UnitVehicle;
use App\Modules\Access\Support\HouseholdUnits;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * PV1 (ACC-20): carga o corrige un vehículo. La placa llega normalizada (mayúsculas, sin espacios) y
 * es única en el condominio: portería la busca para saber de qué vivienda es.
 */
final class SaveVehicle
{
    public function __construct(private readonly HouseholdUnits $units) {}

    /**
     * @param  array{unit_id: int|null, plate: string, kind: VehicleKind, description: string|null}  $data
     */
    public function handle(User $user, ?UnitVehicle $vehicle, array $data): UnitVehicle
    {
        $unitId = $this->units->check($user, $data['unit_id'] ?? $vehicle?->unit_id);
        $taken = UnitVehicle::query()->where('plate', $data['plate'])
            ->when($vehicle !== null, fn ($query) => $query->whereKeyNot($vehicle?->id))->exists();

        if ($taken) {
            throw $this->duplicated();
        }

        $vehicle ??= new UnitVehicle;
        $vehicle->fill(['unit_id' => $unitId, 'plate' => $data['plate'], 'kind' => $data['kind'], 'description' => $data['description']]);
        $vehicle->created_by ??= $user->id;

        try {
            $vehicle->save();
        } catch (UniqueConstraintViolationException) {
            throw $this->duplicated();
        }

        return $vehicle;
    }

    private function duplicated(): ValidationException
    {
        return ValidationException::withMessages(['plate' => __('Esa placa ya está registrada en el condominio.')]);
    }
}
