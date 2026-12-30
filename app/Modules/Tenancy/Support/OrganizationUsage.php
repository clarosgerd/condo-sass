<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Tenancy\Enums\UnitType;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * D8: contadores de uso por administradora, para el panel del superadmin.
 *
 * Cruza condominios a propósito, así que va con el query builder (sin el scope de tenancy de
 * Eloquent): es solo lectura y solo la usa el panel de plataforma.
 *
 * - Viviendas facturables: activas, de tipo vivienda o comercial. Las áreas comunes y la
 *   unidad de administración no cuentan para el plan.
 * - Residentes: personas distintas con alguna vivienda.
 * - Usuarios: personas distintas con membresía activa (residentes y personal).
 *
 * @internal
 */
final class OrganizationUsage
{
    /** Tipos de unidad que cuentan para el tope del plan. */
    public const array BILLABLE_TYPES = [UnitType::Dwelling->value, UnitType::Commercial->value];

    /** Subconsulta: viviendas facturables de la administradora de la fila. */
    public static function unitsSubquery(): Builder
    {
        return DB::table('units')
            ->join('condominiums', 'condominiums.id', '=', 'units.condominium_id')
            ->whereColumn('condominiums.organization_id', 'organizations.id')
            ->where('units.is_active', true)
            ->whereIn('units.type', self::BILLABLE_TYPES)
            ->selectRaw('count(*)');
    }

    /** Subconsulta: residentes distintos de la administradora de la fila. */
    public static function residentsSubquery(): Builder
    {
        return DB::table('unit_residents')
            ->join('condominiums', 'condominiums.id', '=', 'unit_residents.condominium_id')
            ->whereColumn('condominiums.organization_id', 'organizations.id')
            ->selectRaw('count(distinct unit_residents.user_id)');
    }

    /** Subconsulta: usuarios distintos con membresía activa en la administradora de la fila. */
    public static function usersSubquery(): Builder
    {
        return DB::table('memberships')
            ->join('condominiums', 'condominiums.id', '=', 'memberships.condominium_id')
            ->whereColumn('condominiums.organization_id', 'organizations.id')
            ->where('memberships.status', Membership::STATUS_ACTIVE)
            ->selectRaw('count(distinct memberships.user_id)');
    }

    /**
     * Aviso para la administradora cuando supera el tope de su plan (no bloquea nada).
     *
     * @return array{plan: string, units: int, max_units: int}|null
     */
    public static function exceededNotice(Organization $organization): ?array
    {
        $plan = $organization->plan;

        if ($plan?->max_units === null) {
            return null;
        }

        $units = self::billableUnits($organization->id);

        return $plan->isExceededBy($units) ? ['plan' => $plan->name, 'units' => $units, 'max_units' => $plan->max_units] : null;
    }

    /**
     * SP2: viviendas facturables de cada condominio de una administradora; los que no tienen ninguna
     * no aparecen.
     *
     * @return array<int, int>
     */
    public static function billableUnitsByCondominium(int $organizationId): array
    {
        return DB::table('units')
            ->join('condominiums', 'condominiums.id', '=', 'units.condominium_id')
            ->where('condominiums.organization_id', $organizationId)
            ->where('units.is_active', true)
            ->whereIn('units.type', self::BILLABLE_TYPES)
            ->groupBy('units.condominium_id')
            ->selectRaw('units.condominium_id, count(*) as units')
            ->pluck('units', 'units.condominium_id')
            ->mapWithKeys(fn ($units, $id) => [(int) $id => (int) $units])
            ->all();
    }

    /** Viviendas facturables de una administradora. */
    public static function billableUnits(int $organizationId): int
    {
        return DB::table('units')
            ->join('condominiums', 'condominiums.id', '=', 'units.condominium_id')
            ->where('condominiums.organization_id', $organizationId)
            ->where('units.is_active', true)
            ->whereIn('units.type', self::BILLABLE_TYPES)
            ->count();
    }
}
