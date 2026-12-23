<?php

declare(strict_types=1);

namespace App\Modules\Staff;

use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffAttendance;
use App\Modules\Staff\Policies\StaffAssignmentPolicy;
use App\Modules\Staff\Policies\StaffAttendancePolicy;
use App\Shared\Navigation\Navigation;
use App\Shared\Navigation\NavigationItem;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Módulo Staff: el personal propio de la administradora (19-reportes-egresos-personal.md §3). PE1: fichas,
 * documentos y asignaciones a los condominios. PE2: turnos y ausencias. PE3: asistencia.
 */
final class StaffServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Gate::policy(StaffAssignment::class, StaffAssignmentPolicy::class);
        Gate::policy(StaffAttendance::class, StaffAttendancePolicy::class);

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(__DIR__.'/Http/routes.php');
        }

        $navigation = $this->app->make(Navigation::class);
        $navigation->add(new NavigationItem('organization', __('Personal'), 'organization.staff.start', 'id-card', order: 20));
        $navigation->add(new NavigationItem('administration', __('Personal'), 'condominium.staff.index', 'id-card', order: 5));
        $navigation->add(new NavigationItem('general', __('Mi asistencia'), 'staff.own.index', 'clock', order: 80));
    }
}
