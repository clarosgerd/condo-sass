<?php

declare(strict_types=1);

namespace App\Modules\Tenancy;

use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Policies\OrganizationPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Módulo Tenancy: administradoras, condominios, viviendas, membresías e invitaciones.
 * Cada módulo tiene su provider, registrado en bootstrap/providers.php.
 */
final class TenancyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Gate::policy(Organization::class, OrganizationPolicy::class);
    }
}
