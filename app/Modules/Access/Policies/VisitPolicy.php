<?php

declare(strict_types=1);

namespace App\Modules\Access\Policies;

use App\Models\User;
use App\Modules\Access\Models\Visit;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

/**
 * K2: portería (access.register) registra ingresos y ve los del día. M1: la bitácora completa
 * y su exportación (access.view). M2: editar las observaciones. Q2: las suyas, cada residente.
 */
final class VisitPolicy extends TenantPolicy
{
    public function register(User $user): bool
    {
        return $this->allows($user, Permission::AccessRegister);
    }

    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::AccessView);
    }

    /** Q2: quien es residente vigente. Cuáles ve lo decide ResidentVisits. */
    public function viewOwn(User $user): bool
    {
        return app(TenantContext::class)->has() && app(ListResidentUnits::class)->handle($user->id) !== [];
    }

    /**
     * M2 (ACC-07): la administración, en cualquier visita; portería, solo en las de su pantalla (las
     * que siguen adentro y las que salieron hoy, en la zona del condominio).
     */
    /**
     * FV1 (ACC-16): ver, sacar y borrar las fotos de una visita. Las mismas que las observaciones:
     * la administración, todas; portería, las de su pantalla. El directorio no las ve.
     */
    public function photos(User $user, Visit $visit): bool
    {
        return $this->updateNotes($user, $visit);
    }

    public function updateNotes(User $user, Visit $visit): bool
    {
        if ($this->allows($user, Permission::AccessManage, $visit)) {
            return true;
        }

        if (! $this->allows($user, Permission::AccessRegister, $visit)) {
            return false;
        }

        return $visit->exited_at === null || $visit->exited_at->greaterThanOrEqualTo(
            CarbonImmutable::now(app(DescribeActiveCondominium::class)->handle()['timezone'])->startOfDay(),
        );
    }
}
