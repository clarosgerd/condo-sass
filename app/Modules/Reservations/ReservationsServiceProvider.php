<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

use App\Models\User;
use App\Modules\Billing\Events\ChargePaid;
use App\Modules\Reservations\Console\SendReservationRemindersCommand;
use App\Modules\Reservations\Listeners\ConfirmPaidReservation;
use App\Modules\Reservations\Listings\ReservationReportList;
use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Reservations\Policies\AmenityPolicy;
use App\Modules\Reservations\Policies\ReservationPolicy;
use App\Modules\Reservations\Support\ReservationIndicators;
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
 * Módulo Reservations: áreas comunes y sus reservas (18-reservas-backlog.md). RS1: áreas y reglas. RS2: reservas de la
 * administración y bloqueos. RS3: calendario y lista con filtros. RS4: pedidos de
 * residentes y avisos. RS5: API v1. RES-08: reservas pagas (RP1–RP4). RES-09: recordatorios. RE5: reporte de uso.
 */
final class ReservationsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Gate::policy(Amenity::class, AmenityPolicy::class);
        Gate::policy(Reservation::class, ReservationPolicy::class);
        // RP2: la reserva paga se confirma sola cuando se paga su cargo.
        Event::listen(ChargePaid::class, ConfirmPaidReservation::class);
        // RE1: las reservas de hoy y lo pendiente en el panel, para quien ve la lista.
        $this->app->make(Dashboard::class)->register(
            fn (User $user): bool => Gate::forUser($user)->allows('viewAny', Reservation::class),
            fn (): array => $this->app->make(ReservationIndicators::class)->handle(),
        );
        // RE5 (REP-10): el uso de las áreas en Excel.
        $this->app->make(ExportRegistry::class)->register(
            'reservations.report',
            fn (User $user): bool => Gate::forUser($user)->allows('viewAny', Reservation::class),
            fn (array $params) => new ReservationReportList(Request::create('/', 'GET', $params)),
        );

        if ($this->app->runningInConsole()) {
            $this->commands([SendReservationRemindersCommand::class]);
        }

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(__DIR__.'/Http/routes.php');
            Route::middleware(['api', 'auth:sanctum', 'throttle:api', 'condominium.api'])
                ->prefix('api/v1')->name('api.v1.')
                ->group(__DIR__.'/Http/api.php');
        }

        $navigation = $this->app->make(Navigation::class);
        $navigation->section('reservations', __('Reservas'), order: 28);
        $navigation->add(new NavigationItem('reservations', __('Reservas'), 'condominium.reservations.calendar', 'calendar-check', order: 10));
        $navigation->add(new NavigationItem('reservations', __('Reporte de uso'), 'condominium.reservations.report', 'bar-chart', order: 80));
        $navigation->add(new NavigationItem('reservations', __('Mis reservas'), 'condominium.my-reservations.index', 'calendar-plus', order: 20));
        $navigation->add(new NavigationItem('reservations', __('Áreas comunes'), 'condominium.reservations.amenities.index', 'calendar-days', order: 90));
    }
}
