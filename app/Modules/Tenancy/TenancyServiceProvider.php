<?php

declare(strict_types=1);

namespace App\Modules\Tenancy;

use App\Modules\Tenancy\Console\CondominiumSummaryCommand;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Policies\OrganizationPolicy;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Módulo Tenancy: administradoras, condominios, viviendas, membresías e invitaciones.
 * Cada módulo tiene su provider, registrado en bootstrap/providers.php.
 */
final class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Una instancia por petición o job: el worker la reinicia entre jobs.
        $this->app->scoped(TenantContext::class);
    }

    public function boot(Router $router): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Gate::policy(Organization::class, OrganizationPolicy::class);

        // Las rutas de negocio de la web van con ['auth', 'condominium'].
        $router->aliasMiddleware('condominium', ResolveCondominium::class);

        if ($this->app->runningInConsole()) {
            $this->commands([CondominiumSummaryCommand::class]);
        }
    }
}
