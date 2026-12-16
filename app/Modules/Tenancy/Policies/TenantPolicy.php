<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Policies;

use App\Models\User;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Authorization\TenantAuthorization;
use Illuminate\Database\Eloquent\Model;

/**
 * Base de las Policies de recursos de un condominio (B6). Cada habilidad se resuelve con un permiso
 * del catálogo, siempre dentro del condominio activo:
 *
 *     public function update(User $user, Unit $unit): bool
 *     {
 *         return $this->allows($user, Permission::UnitsManage, $unit);
 *     }
 */
abstract class TenantPolicy
{
    protected function allows(User $user, Permission $permission, ?Model $model = null): bool
    {
        return app(TenantAuthorization::class)->allows($user, $permission, $model);
    }
}
