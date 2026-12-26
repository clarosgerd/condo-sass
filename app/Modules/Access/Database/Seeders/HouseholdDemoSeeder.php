<?php

declare(strict_types=1);

namespace App\Modules\Access\Database\Seeders;

use App\Models\User;
use App\Modules\Access\Enums\PetSpecies;
use App\Modules\Access\Enums\VehicleKind;
use App\Modules\Access\Models\UnitPet;
use App\Modules\Access\Models\UnitVehicle;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * PV1 (ACC-20): mascotas y vehículos de ejemplo en cada condominio: Luna (la perra de perdidos y
 * encontrados) y un auto en la vivienda del propietario; un gato y una moto en la del inquilino. Sin
 * fotos. Idempotente: si ya hay alguno, no hace nada.
 */
final class HouseholdDemoSeeder extends Seeder
{
    public function run(RunForEachCondominium $forEach, ListResidentUnits $units): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Los datos de ejemplo no se cargan en producción.');
        }

        $owner = User::query()->where('email', 'propietario@demo.test')->value('id');
        $tenant = User::query()->where('email', 'inquilino@demo.test')->value('id');

        if (! is_int($owner) || ! is_int($tenant)) {
            return;
        }

        $forEach->handle(function () use ($units, $owner, $tenant): void {
            if (UnitPet::query()->exists() || UnitVehicle::query()->exists()) {
                return;
            }

            $ownerUnit = $units->handle($owner)[0]['id'] ?? null;
            $tenantUnit = $units->handle($tenant)[0]['id'] ?? null;

            foreach ([[$ownerUnit, $owner, 'Luna', PetSpecies::Dog, 'Salchicha marrón, collar rojo'], [$tenantUnit, $tenant, 'Michi', PetSpecies::Cat, 'Gris atigrado']] as [$unitId, $userId, $name, $species, $description]) {
                if ($unitId !== null) {
                    $pet = new UnitPet(['unit_id' => $unitId, 'name' => $name, 'species' => $species, 'description' => $description]);
                    $pet->created_by = $userId;
                    $pet->save();
                }
            }

            foreach ([[$ownerUnit, $owner, '2345ABC', VehicleKind::Car, 'Toyota Yaris blanco'], [$tenantUnit, $tenant, '4821KLM', VehicleKind::Motorcycle, 'Honda azul']] as [$unitId, $userId, $plate, $kind, $description]) {
                if ($unitId !== null && ! UnitVehicle::query()->where('plate', $plate)->exists()) {
                    $vehicle = new UnitVehicle(['unit_id' => $unitId, 'plate' => $plate, 'kind' => $kind, 'description' => $description]);
                    $vehicle->created_by = $userId;
                    $vehicle->save();
                }
            }
        });
    }
}
