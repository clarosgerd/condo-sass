<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\OrganizationManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * SP1 (PLT-08): las administradoras por las que alguien habla con la plataforma: las que tiene a cargo
 * (responsable) y las de los condominios donde es administrador, con membresía activa. Las rechazadas no
 * cuentan. Para que otros módulos no lean las tablas de Tenancy.
 */
final class ListAdministeredOrganizations
{
    /**
     * @return Builder<Organization> ordenado por nombre
     */
    public function handle(User $user): Builder
    {
        $adminCondominiums = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', $user->getMorphClass())
            ->where('model_has_roles.model_id', $user->id)
            ->where('roles.name', CondominiumRole::Admin->value)
            ->whereIn('model_has_roles.condominium_id', Membership::query()
                ->where('user_id', $user->id)->where('status', Membership::STATUS_ACTIVE)->select('condominium_id'))
            ->select('model_has_roles.condominium_id');

        return Organization::query()
            ->where('status', '!=', OrganizationStatus::Rejected->value)
            ->where(fn (Builder $query) => $query
                ->whereIn('id', OrganizationManager::query()->where('user_id', $user->id)->select('organization_id'))
                ->orWhereIn('id', Condominium::query()->whereIn('id', $adminCondominiums)->select('organization_id')))
            ->orderBy('name')->orderBy('id');
    }

    public function includes(User $user, int $organizationId): bool
    {
        return $this->handle($user)->whereKey($organizationId)->exists();
    }
}
