<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Support\DemoSeeding;
use App\Shared\Tenancy\TenantContext;
use Closure;

/**
 * Recorre los condominios de administradoras activas y ejecuta el bloque dentro de cada uno, con
 * su condominio activo. Es la base de comandos y tareas programadas por condominio (recurrencias,
 * retención de fotos, cargos del mes).
 *
 * Va de a lotes por id para no cargar todos los condominios en memoria.
 *
 * SP3: mientras se carga la administradora Demo (`DemoSeeding::run`), recorre solo sus condominios.
 */
final class RunForEachCondominium
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @param  Closure(Condominium): void  $callback
     * @return int cantidad de condominios recorridos
     */
    public function handle(Closure $callback): int
    {
        $count = 0;

        Condominium::query()
            ->whereHas('organization', fn ($query) => $query->where('status', OrganizationStatus::Active->value))
            ->when(DemoSeeding::active(), fn ($query) => $query->where('organization_id', DemoSeeding::organizationId() ?? 0))
            ->lazyById(100)
            ->each(function (Condominium $condominium) use ($callback, &$count): void {
                $this->tenant->run($condominium->id, fn () => $callback($condominium));
                $count++;
            });

        return $count;
    }
}
