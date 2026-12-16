<?php

declare(strict_types=1);

namespace App\Shared\Jobs;

use App\Shared\Tenancy\NoTenantContextException;
use App\Shared\Tenancy\TenantContext;
use Closure;

/**
 * Middleware de job: ejecuta el job dentro del condominio indicado en su propiedad pública
 * `$condominiumId` y al terminar restaura el contexto anterior. Un job sin condominio falla
 * cerrado: no se ejecuta.
 */
final class RunInTenant
{
    public function handle(object $job, Closure $next): mixed
    {
        $condominiumId = property_exists($job, 'condominiumId') ? $job->condominiumId : null;

        if (! is_int($condominiumId) || $condominiumId <= 0) {
            throw new NoTenantContextException(__('El job :job no indica en qué condominio corre.', [
                'job' => $job::class,
            ]));
        }

        return app(TenantContext::class)->run($condominiumId, fn () => $next($job));
    }
}
