<?php

declare(strict_types=1);

namespace App\Modules\Tenancy;

use App\Modules\Tenancy\Authorization\TenantAuthorization;
use App\Modules\Tenancy\Console\CondominiumSummaryCommand;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Modules\Tenancy\Models\UserInvitation;
use App\Modules\Tenancy\Policies\CondominiumPolicy;
use App\Modules\Tenancy\Policies\OrganizationPolicy;
use App\Modules\Tenancy\Policies\UnitPolicy;
use App\Modules\Tenancy\Policies\UnitResidentPolicy;
use App\Modules\Tenancy\Policies\UserInvitationPolicy;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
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
        $this->app->scoped(TenantAuthorization::class);
    }

    public function boot(Router $router): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Gate::policy(Organization::class, OrganizationPolicy::class);
        Gate::policy(Condominium::class, CondominiumPolicy::class);
        Gate::policy(Unit::class, UnitPolicy::class);
        Gate::policy(UnitResident::class, UnitResidentPolicy::class);
        Gate::policy(UserInvitation::class, UserInvitationPolicy::class);

        // El enlace de la invitación trae el token; se busca por su hash en cualquier condominio.
        Route::bind('invitationToken', fn (string $token): UserInvitation => UserInvitation::findByToken($token) ?? abort(404));

        // Las rutas de negocio de la web van con ['auth', 'condominium'].
        $router->aliasMiddleware('condominium', ResolveCondominium::class);

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(__DIR__.'/Http/routes.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([CondominiumSummaryCommand::class]);
        }
    }
}
