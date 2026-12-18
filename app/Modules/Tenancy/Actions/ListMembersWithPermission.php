<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Models\Membership;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * J2: quiénes del condominio activo tienen un permiso por su rol (p. ej. billing.manage: a quién
 * avisarle de una solicitud de pago nueva), con membresía activa. Para que otros módulos no lean las
 * tablas de Tenancy.
 */
final class ListMembersWithPermission
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @return Builder<User> ordenado por nombre
     */
    public function handle(Permission $permission): Builder
    {
        $condominiumId = $this->tenant->idOrFail();
        $roles = array_values(array_map(
            fn (CondominiumRole $role) => $role->value,
            array_filter(CondominiumRole::cases(), fn (CondominiumRole $role) => in_array($permission, $role->permissions(), true)),
        ));

        return User::query()
            ->whereIn('users.id', Membership::query()
                ->where('condominium_id', $condominiumId)
                ->where('status', Membership::STATUS_ACTIVE)
                ->select('user_id'))
            ->whereIn('users.id', DB::table('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('model_has_roles.condominium_id', $condominiumId)
                ->where('model_has_roles.model_type', (new User)->getMorphClass())
                ->whereIn('roles.name', $roles)
                ->select('model_has_roles.model_id'))
            ->orderBy('users.name')->orderBy('users.id');
    }
}
