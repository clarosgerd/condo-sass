<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Modules\Access\Listeners\BlockUnitDeletionWithVisits;
use App\Modules\Access\Listeners\CreateDefaultAccessPoint;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\Visit;
use App\Modules\Access\Policies\AccessPointPolicy;
use App\Modules\Access\Policies\VisitPolicy;
use App\Modules\Tenancy\Events\CondominiumCreated;
use App\Modules\Tenancy\Events\UnitDeleting;
use App\Shared\Navigation\Navigation;
use App\Shared\Navigation\NavigationItem;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Módulo Access: portería, el cuaderno digital de la fase 2A-1 (12-fase-2a1-backlog.md).
 * K1: puntos de acceso. K2: registro de ingresos.
 */
final class AccessServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Gate::policy(AccessPoint::class, AccessPointPolicy::class);
        Gate::policy(Visit::class, VisitPolicy::class);

        Event::listen(CondominiumCreated::class, CreateDefaultAccessPoint::class);
        Event::listen(UnitDeleting::class, BlockUnitDeletionWithVisits::class);

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(__DIR__.'/Http/routes.php');
        }

        $navigation = $this->app->make(Navigation::class);
        $navigation->section('access', __('Portería'), order: 25);
        $navigation->add(new NavigationItem('access', __('Registrar ingreso'), 'condominium.access.gate', 'log-in', order: 10));
        $navigation->add(new NavigationItem('access', __('Puntos de acceso'), 'condominium.access.points.index', 'map-pin', order: 90));
    }
}
