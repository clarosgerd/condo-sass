<?php

declare(strict_types=1);

namespace App\Modules\Support;

use App\Modules\Support\Models\SupportTicket;
use App\Modules\Support\Policies\SupportTicketPolicy;
use App\Shared\Navigation\Navigation;
use App\Shared\Navigation\NavigationItem;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Módulo Support (PLT-08): la administradora le escribe al soporte de la plataforma y el superadmin
 * responde desde su panel (SP1).
 */
final class SupportServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Gate::policy(SupportTicket::class, SupportTicketPolicy::class);

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(__DIR__.'/Http/routes.php');
        }

        $navigation = $this->app->make(Navigation::class);
        $navigation->add(new NavigationItem('organization', __('Soporte'), 'support.index', 'life-buoy', order: 90));
        $navigation->add(new NavigationItem('platform', __('Soporte'), 'platform.support.index', 'life-buoy', order: 40));
    }
}
