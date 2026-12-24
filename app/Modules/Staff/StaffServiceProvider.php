<?php

declare(strict_types=1);

namespace App\Modules\Staff;

use App\Models\User;
use App\Modules\Staff\Console\NotifyStaffDocumentsCommand;
use App\Modules\Staff\Console\NotifyUncoveredShiftsCommand;
use App\Modules\Staff\Listings\AttendanceList;
use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffAttendance;
use App\Modules\Staff\Policies\StaffAssignmentPolicy;
use App\Modules\Staff\Policies\StaffAttendancePolicy;
use App\Modules\Staff\Support\StaffIndicators;
use App\Shared\Dashboard\Dashboard;
use App\Shared\Export\ExportRegistry;
use App\Shared\Navigation\Navigation;
use App\Shared\Navigation\NavigationItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Módulo Staff: el personal propio de la administradora (19-reportes-egresos-personal.md §3). PE1: fichas,
 * documentos y asignaciones a los condominios. PE2: turnos y ausencias. PE3: asistencia. PE4: reportes y avisos.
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

        if ($this->app->runningInConsole()) {
            $this->commands([NotifyStaffDocumentsCommand::class, NotifyUncoveredShiftsCommand::class]);
        }

        // PE4: los turnos sin cubrir hoy, para quien ve la asistencia.
        $this->app->make(Dashboard::class)->register(
            fn (User $user): bool => Gate::forUser($user)->allows('viewAny', StaffAttendance::class),
            fn (): array => $this->app->make(StaffIndicators::class)->handle(),
        );

        // PE4: la asistencia del período en Excel y PDF; los nombres, solo para quien los ve.
        $registry = $this->app->make(ExportRegistry::class);
        $registry->register(
            'staff.attendance',
            fn (User $user): bool => Gate::forUser($user)->allows('summary', StaffAttendance::class),
            fn (array $params) => new AttendanceList(Request::create('/', 'GET', $params), names: false),
        );
        $registry->register(
            'staff.attendance-people',
            fn (User $user): bool => Gate::forUser($user)->allows('viewAny', StaffAttendance::class),
            fn (array $params) => new AttendanceList(Request::create('/', 'GET', $params), names: true),
        );

        $navigation = $this->app->make(Navigation::class);
        $navigation->add(new NavigationItem('organization', __('Personal'), 'organization.staff.start', 'id-card', order: 20));
        $navigation->add(new NavigationItem('administration', __('Personal'), 'condominium.staff.index', 'id-card', order: 5));
        $navigation->add(new NavigationItem('administration', __('Asistencia del personal'), 'condominium.staff.report', 'clock', order: 6));
        $navigation->add(new NavigationItem('organization', __('Asistencia'), 'organization.staff.report-start', 'clock', order: 21));
        $navigation->add(new NavigationItem('general', __('Mi asistencia'), 'staff.own.index', 'clock', order: 80));
    }
}
