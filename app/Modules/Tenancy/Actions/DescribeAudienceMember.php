<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Models\UnitResident;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * I2: lo que hace falta para saber si algo dirigido a una audiencia le llega a una persona en el
 * condominio activo: sus roles (sin membresía activa, ninguno) y los bloques de sus unidades
 * vigentes. La misma regla que ListAudience, vista desde la persona.
 */
final class DescribeAudienceMember
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @return array{roles: list<CondominiumRole>, blocks: list<string>}
     */
    public function handle(int $userId): array
    {
        $condominiumId = $this->tenant->idOrFail();

        $active = Membership::query()
            ->where('condominium_id', $condominiumId)
            ->where('user_id', $userId)
            ->where('status', Membership::STATUS_ACTIVE)
            ->exists();

        if (! $active) {
            return ['roles' => [], 'blocks' => []];
        }

        $roles = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.condominium_id', $condominiumId)
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->where('model_has_roles.model_id', $userId)
            ->pluck('roles.name')
            ->map(fn (mixed $name) => CondominiumRole::tryFrom((string) $name))
            ->filter()
            ->values()
            ->all();

        $today = now()->toDateString();
        $blocks = UnitResident::query()
            ->where('user_id', $userId)
            ->where(fn ($current) => $current->whereNull('until')->orWhere('until', '>=', $today))
            ->whereHas('unit', fn ($unit) => $unit->where('is_active', true)->whereNotNull('block'))
            ->with('unit:id,block')
            ->get()
            ->map(fn (UnitResident $resident) => (string) $resident->unit->block)
            ->unique()
            ->values()
            ->all();

        return ['roles' => array_values($roles), 'blocks' => array_values($blocks)];
    }
}
