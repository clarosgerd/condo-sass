<?php

declare(strict_types=1);

namespace App\Modules\Exports;

use App\Modules\Exports\Console\PruneExportsCommand;
use App\Modules\Exports\Models\Export;
use App\Modules\Exports\Policies\ExportPolicy;
use App\Shared\Export\ExportRegistry;
use App\Shared\Navigation\Navigation;
use App\Shared\Navigation\NavigationItem;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Módulo Exports (J1, PLT-02): exportar listados a Excel y PDF. Los módulos registran sus listados
 * en ExportRegistry (App\Shared\Export); acá viven la descarga, la cola y "Exportaciones".
 */
final class ExportsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ExportRegistry::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'exports');

        Gate::policy(Export::class, ExportPolicy::class);

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(__DIR__.'/Http/routes.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([PruneExportsCommand::class]);
        }

        $navigation = $this->app->make(Navigation::class);
        $navigation->add(new NavigationItem('general', __('Exportaciones'), 'condominium.exports.index', 'download', order: 90));
    }
}
