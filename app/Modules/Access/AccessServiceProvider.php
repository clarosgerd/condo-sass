<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Modules\Access\Console\CloseRoundsCommand;
use App\Modules\Access\Console\PurgeVisitPhotosCommand;
use App\Modules\Access\Listeners\BlockUnitDeletionWithVisits;
use App\Modules\Access\Listeners\CreateDefaultAccessPoint;
use App\Modules\Access\Listings\GateReportList;
use App\Modules\Access\Listings\VisitLog;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\AccessSettings;
use App\Modules\Access\Models\Alarm;
use App\Modules\Access\Models\AuthorizedVisitor;
use App\Modules\Access\Models\LostFoundPost;
use App\Modules\Access\Models\RestrictedPerson;
use App\Modules\Access\Models\RoundCheckpoint;
use App\Modules\Access\Models\RoundSchedule;
use App\Modules\Access\Models\UnitPet;
use App\Modules\Access\Models\UnitVehicle;
use App\Modules\Access\Models\Visit;
use App\Modules\Access\Models\VisitInvitation;
use App\Modules\Access\Policies\AccessPointPolicy;
use App\Modules\Access\Policies\AccessSettingsPolicy;
use App\Modules\Access\Policies\AlarmPolicy;
use App\Modules\Access\Policies\AuthorizedVisitorPolicy;
use App\Modules\Access\Policies\HouseholdPolicy;
use App\Modules\Access\Policies\LostFoundPostPolicy;
use App\Modules\Access\Policies\RestrictedPersonPolicy;
use App\Modules\Access\Policies\RoundPolicy;
use App\Modules\Access\Policies\VisitInvitationPolicy;
use App\Modules\Access\Policies\VisitPolicy;
use App\Modules\Access\Support\AccessIndicators;
use App\Modules\Tenancy\Events\CondominiumCreated;
use App\Modules\Tenancy\Events\UnitDeleting;
use App\Shared\Dashboard\Dashboard;
use App\Shared\Export\ExportRegistry;
use App\Shared\Navigation\Navigation;
use App\Shared\Navigation\NavigationItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Módulo Access: portería, el cuaderno digital de la fase 2A-1 (12-fase-2a1-backlog.md).
 * K1: puntos de acceso. K2 y K3: ingresos y salidas. L1 y L2: restringidos y sugerencias.
 * M1: bitácora con exportación. M2: observaciones. M3: API del guardia.
 * Fase 2A-2 (13-fase-2a2-backlog.md): N1 y N2, invitaciones de los residentes.
 * O1: escanearlas en portería. O3: las de la administración.
 * P1 y P2: personal doméstico y visitas frecuentes, y cómo las reconoce portería.
 * Q1: aviso a quien espera la visita. Q2: las visitas que ve cada residente.
 * AL1 (ACC-18): la alarma de los residentes, que atienden portería y la administración.
 * LF1 (ACC-19): perdidos y encontrados.
 * FV1 (ACC-16): fotos de las visitas, que se borran solas (porteria:borrar-fotos).
 * RD1 (ACC-17): rondas con QR y horario; porteria:cerrar-rondas avisa las que no se hicieron.
 */
final class AccessServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Gate::policy(AccessPoint::class, AccessPointPolicy::class);
        Gate::policy(Visit::class, VisitPolicy::class);
        Gate::policy(RestrictedPerson::class, RestrictedPersonPolicy::class);
        Gate::policy(VisitInvitation::class, VisitInvitationPolicy::class);
        Gate::policy(AuthorizedVisitor::class, AuthorizedVisitorPolicy::class);
        Gate::policy(Alarm::class, AlarmPolicy::class);
        Gate::policy(LostFoundPost::class, LostFoundPostPolicy::class);
        Gate::policy(UnitPet::class, HouseholdPolicy::class);
        Gate::policy(UnitVehicle::class, HouseholdPolicy::class);
        Gate::policy(AccessSettings::class, AccessSettingsPolicy::class);
        Gate::policy(RoundCheckpoint::class, RoundPolicy::class);
        Gate::policy(RoundSchedule::class, RoundPolicy::class);

        if ($this->app->runningInConsole()) {
            $this->commands([PurgeVisitPhotosCommand::class, CloseRoundsCommand::class]);
        }

        Event::listen(CondominiumCreated::class, CreateDefaultAccessPoint::class);
        Event::listen(UnitDeleting::class, BlockUnitDeletionWithVisits::class);

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(__DIR__.'/Http/routes.php');
            // M3: la API del guardia, dentro del condominio de X-Condominium-Id.
            Route::middleware(['api', 'auth:sanctum', 'throttle:api', 'condominium.api'])
                ->prefix('api/v1')->name('api.v1.')
                ->group(__DIR__.'/Http/api.php');
        }

        $navigation = $this->app->make(Navigation::class);
        $navigation->section('access', __('Portería'), order: 25);
        $navigation->add(new NavigationItem('access', __('Alarma'), 'condominium.alarm.index', 'siren', order: 5));
        $navigation->add(new NavigationItem('access', __('Registrar ingreso'), 'condominium.access.gate', 'log-in', order: 10));
        $navigation->add(new NavigationItem('access', __('Alarmas'), 'condominium.access.alarms.index', 'siren', order: 15));
        $navigation->add(new NavigationItem('access', __('Hacer ronda'), 'condominium.access.rounds.scan', 'scan-line', order: 17));
        $navigation->add(new NavigationItem('access', __('Bitácora'), 'condominium.access.log', 'notebook-pen', order: 20));
        $navigation->add(new NavigationItem('access', __('Reporte de ingresos'), 'condominium.access.report', 'bar-chart', order: 25));
        $navigation->add(new NavigationItem('access', __('Rondas'), 'condominium.access.rounds.index', 'route', order: 27));
        $navigation->add(new NavigationItem('access', __('Mis visitas'), 'condominium.access.invitations.index', 'ticket', order: 30));
        $navigation->add(new NavigationItem('access', __('Mis visitas frecuentes'), 'condominium.access.frequent.mine.index', 'user-check', order: 35));
        $navigation->add(new NavigationItem('access', __('Perdidos y encontrados'), 'condominium.lost-found.index', 'search', order: 38));
        $navigation->add(new NavigationItem('access', __('Mascotas y vehículos'), 'condominium.household.index', 'paw-print', order: 39));
        $navigation->add(new NavigationItem('access', __('Invitaciones'), 'condominium.access.guests.index', 'ticket', order: 40));
        $navigation->add(new NavigationItem('access', __('Visitas frecuentes'), 'condominium.access.frequent.index', 'user-check', order: 50));
        $navigation->add(new NavigationItem('access', __('Restringidos'), 'condominium.access.restricted.index', 'shield-alert', order: 80));
        $navigation->add(new NavigationItem('access', __('Puntos de acceso'), 'condominium.access.points.index', 'map-pin', order: 90));

        // RE1: la portería de hoy en el panel, para quien ve la bitácora.
        $this->app->make(Dashboard::class)->register(
            fn (User $user): bool => Gate::forUser($user)->allows('viewAny', Visit::class),
            fn (): array => $this->app->make(AccessIndicators::class)->handle(),
        );

        // M1: la bitácora se exporta con los mismos filtros y la misma habilidad que su pantalla.
        $this->app->make(ExportRegistry::class)->register(
            'access.visits',
            fn (User $user): bool => Gate::forUser($user)->allows('viewAny', Visit::class),
            fn (array $params) => new VisitLog(Request::create('/', 'GET', $params)),
        );
        $this->app->make(ExportRegistry::class)->register(
            'access.report',
            fn (User $user): bool => Gate::forUser($user)->allows('viewAny', Visit::class),
            fn (array $params) => new GateReportList(Request::create('/', 'GET', $params)),
        );
    }
}
