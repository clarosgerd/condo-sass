<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Policies;

use App\Models\User;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Models\UnitResident;

/**
 * C4: residentes de una vivienda. Verlos: administración, directorio, contador; gestionarlos:
 * administración. Agregar se autoriza sobre la vivienda (ver ruta).
 */
final class UnitResidentPolicy extends TenantPolicy
{
    /** C8: el listado de todos los residentes del condominio. */
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::ResidentsView);
    }

    public function update(User $user, UnitResident $resident): bool
    {
        return $this->allows($user, Permission::ResidentsManage, $resident);
    }

    public function delete(User $user, UnitResident $resident): bool
    {
        return $this->allows($user, Permission::ResidentsManage, $resident);
    }
}
