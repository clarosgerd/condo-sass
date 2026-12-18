<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Models\UnitResident;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * I2: a quiénes llega algo dirigido a una audiencia del condominio activo, para que Community no
 * lea las tablas de Tenancy. Siempre personas con membresía activa en el condominio.
 *
 * - Sin filtro: todos los que tienen un rol, menos mantenimiento (01-producto §3: comunicados, —).
 * - Con rol: quienes tienen ese rol.
 * - Con bloque: los residentes vigentes de las unidades activas de ese bloque.
 */
final class ListAudience
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @return Builder<User> ordenado por nombre
     */
    public function handle(?CondominiumRole $role = null, ?string $block = null): Builder
    {
        $condominiumId = $this->tenant->idOrFail();

        $query = User::query()
            ->whereIn('users.id', Membership::query()
                ->where('condominium_id', $condominiumId)
                ->where('status', Membership::STATUS_ACTIVE)
                ->select('user_id'));

        if ($block !== null) {
            $today = now()->toDateString();

            return $query
                ->whereIn('users.id', UnitResident::query()
                    ->where(fn ($current) => $current->whereNull('until')->orWhere('until', '>=', $today))
                    ->whereHas('unit', fn ($unit) => $unit->where('is_active', true)->where('block', $block))
                    ->select('user_id'))
                ->orderBy('users.name')->orderBy('users.id');
        }

        $roles = $role === null
            ? array_values(array_map(fn (CondominiumRole $item) => $item->value, array_filter(CondominiumRole::cases(), fn (CondominiumRole $item) => $item !== CondominiumRole::Maintenance)))
            : [$role->value];

        return $query
            ->whereIn('users.id', DB::table('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('model_has_roles.condominium_id', $condominiumId)
                ->where('model_has_roles.model_type', (new User)->getMorphClass())
                ->whereIn('roles.name', $roles)
                ->select('model_has_roles.model_id'))
            ->orderBy('users.name')->orderBy('users.id');
    }
}
