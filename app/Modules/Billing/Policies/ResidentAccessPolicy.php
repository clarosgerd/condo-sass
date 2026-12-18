<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use App\Shared\Tenancy\TenantContext;

/**
 * I1 (portal del residente): lo que ve un residente vigente, solo de sus unidades que reciben cargos
 * en el condominio activo. Las unidades llegan por número (en la ruta o en la consulta), no como
 * modelo: son de Tenancy. Se registran como habilidades `billing.resident` y `billing.own-unit`.
 */
final class ResidentAccessPolicy
{
    public const string RESIDENT = 'billing.resident';

    public const string OWN_UNIT = 'billing.own-unit';

    /** Tiene al menos una unidad suya que recibe cargos. */
    public function resident(User $user): bool
    {
        return app(TenantContext::class)->has() && app(ListResidentUnits::class)->handle($user->id) !== [];
    }

    /** Esa unidad es suya hoy. */
    public function ownUnit(User $user, mixed $unit): bool
    {
        return app(TenantContext::class)->has()
            && is_numeric($unit)
            && app(ListResidentUnits::class)->includes($user->id, (int) $unit);
    }
}
