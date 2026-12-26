<?php

declare(strict_types=1);

namespace App\Modules\Access\Policies;

use App\Models\User;
use App\Modules\Access\Models\UnitPet;
use App\Modules\Access\Models\UnitVehicle;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * PV1 (ACC-20): mascotas y vehículos. Cada residente ve y carga los de su vivienda
 * (household.register); portería ve todos (household.view); la administración ve y carga los de
 * cualquiera (household.manage). Ni los vecinos ni el directorio ven los de otras viviendas.
 */
final class HouseholdPolicy extends TenantPolicy
{
    public function __construct(private readonly ListResidentUnits $units) {}

    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::HouseholdRegister) || $this->viewAll($user);
    }

    /** Ver los de todas las viviendas y buscar una placa. */
    public function viewAll(User $user): bool
    {
        return $this->allows($user, Permission::HouseholdView) || $this->manageAll($user);
    }

    /** Cargar o corregir los de cualquier vivienda. */
    public function manageAll(User $user): bool
    {
        return $this->allows($user, Permission::HouseholdManage);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::HouseholdRegister) || $this->manageAll($user);
    }

    public function view(User $user, UnitPet|UnitVehicle $item): bool
    {
        return $this->viewAll($user) || $this->own($user, $item);
    }

    public function update(User $user, UnitPet|UnitVehicle $item): bool
    {
        return $this->manageAll($user) || $this->own($user, $item);
    }

    public function delete(User $user, UnitPet|UnitVehicle $item): bool
    {
        return $this->update($user, $item);
    }

    private function own(User $user, UnitPet|UnitVehicle $item): bool
    {
        return $this->allows($user, Permission::HouseholdRegister, $item) && $this->units->includes($user->id, $item->unit_id);
    }
}
