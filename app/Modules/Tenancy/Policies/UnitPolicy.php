<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Policies;

use App\Models\User;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;

/**
 * C3: ver viviendas (administración, directorio, contador) y gestionarlas (administración).
 */
final class UnitPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::UnitsView);
    }

    /**
     * D4: sus propias viviendas. Cualquier miembro del condominio activo (el middleware ya
     * verificó la membresía); la consulta filtra por el usuario.
     */
    public function viewMine(User $user): bool
    {
        return app(TenantContext::class)->has();
    }

    public function view(User $user, Unit $unit): bool
    {
        return $this->allows($user, Permission::UnitsView, $unit);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::UnitsManage);
    }

    /** C5: importar crea y cambia viviendas y residentes. */
    public function import(User $user): bool
    {
        return $this->allows($user, Permission::UnitsManage) && $this->allows($user, Permission::ResidentsManage);
    }

    public function update(User $user, Unit $unit): bool
    {
        return $this->allows($user, Permission::UnitsManage, $unit);
    }

    /** Ver y agregar residentes de la vivienda (C4). */
    public function viewResidents(User $user, Unit $unit): bool
    {
        return $this->allows($user, Permission::ResidentsView, $unit);
    }

    public function addResident(User $user, Unit $unit): bool
    {
        return $this->allows($user, Permission::ResidentsManage, $unit);
    }

    public function delete(User $user, Unit $unit): bool
    {
        return ! $unit->isAdministration() && $this->allows($user, Permission::UnitsManage, $unit);
    }
}
