<?php

namespace App\Providers;

use App\Shared\Navigation\Navigation;
use App\Shared\Navigation\NavigationItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(Navigation::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureNavigation();
    }

    /**
     * D1: secciones comunes del menú. Cada módulo suma las suyas en su provider.
     */
    protected function configureNavigation(): void
    {
        $navigation = $this->app->make(Navigation::class);
        $navigation->section('general', __('General'), order: 0);
        $navigation->section('administration', __('Administración'), order: 50);
        $navigation->section('platform', __('Plataforma'), order: 90);

        $navigation->add(new NavigationItem('general', __('Panel'), 'dashboard', 'layout-grid', order: 0));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
