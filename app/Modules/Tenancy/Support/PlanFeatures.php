<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Plan;
use App\Shared\Tenancy\TenantContext;

/**
 * SP4 (doc 22): las funciones que da el plan de la administradora del condominio activo. La Demo
 * las tiene todas; sin plan, ninguna.
 *
 * Cada función es una habilidad `plan.<función>` (p. ej. `plan.utilities`), sin argumentos, así
 * una ruta la pide con `->can('plan.utilities')` y el menú la oculta solo (App\Shared\Navigation).
 */
final class PlanFeatures
{
    public const string PREFIX = 'plan.';

    public static function ability(string $feature): string
    {
        return self::PREFIX.$feature;
    }

    /**
     * @return list<string>
     */
    public static function ofCondominium(int $condominiumId): array
    {
        $plan = Condominium::query()->with('organization.plan')->find($condominiumId)?->organization?->plan;

        if ($plan === null) {
            return [];
        }

        $features = [];

        foreach (array_keys(Plan::FEATURES) as $feature) {
            if ($plan->hasFeature($feature)) {
                $features[] = $feature;
            }
        }

        return $features;
    }

    /** Si el plan del condominio activo tiene la función. Fuera de un condominio, no. */
    public static function allows(string $feature): bool
    {
        $condominiumId = app(TenantContext::class)->id();

        return $condominiumId !== null && in_array($feature, self::ofCondominium($condominiumId), true);
    }
}
