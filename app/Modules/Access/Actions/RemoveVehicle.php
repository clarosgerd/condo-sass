<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\UnitVehicle;

/**
 * PV1 (ACC-20): borra un vehículo.
 */
final class RemoveVehicle
{
    public function handle(UnitVehicle $vehicle): void
    {
        $vehicle->delete();
    }
}
