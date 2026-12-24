<?php

declare(strict_types=1);

namespace App\Modules\Tasks;

use App\Models\User;
use App\Modules\Tasks\Console\GenerateRecurringTasksCommand;
use App\Modules\Tasks\Console\NotifyDueTasksCommand;
use App\Modules\Tasks\Listeners\CreateDefaultCatalogs;
use App\Modules\Tasks\Listings\TaskList;
use App\Modules\Tasks\Listings\TaskReportList;
use App\Modules\Tasks\Models\Location;
use App\Modules\Tasks\Models\RecurringTask;
use App\Modules\Tasks\Models\ResidentRequest;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskAttachment;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tasks\Models\TaskComment;
use App\Modules\Tasks\Policies\CatalogPolicy;
use App\Modules\Tasks\Policies\RecurringTaskPolicy;
use App\Modules\Tasks\Policies\ResidentRequestPolicy;
use App\Modules\Tasks\Policies\TaskEntryPolicy;
use App\Modules\Tasks\Policies\TaskPolicy;
use App\Modules\Tasks\Support\TaskIndicators;
use App\Modules\Tenancy\Events\CondominiumCreated;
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
 * Módulo Tasks: tareas y solicitudes (14-tareas-backlog.md). R1: categorías y ubicaciones. R2: tareas
 * con número, lista y exportación. R3: tablero. S1: adjuntos. S2: comentarios e historial. S3:
 * archivar, restaurar y borrar. T1 y T2: solicitudes de los residentes. T3: avisos. T4: API. RC1 y RC2:
 * tareas recurrentes (TAR-12).
 */
final class TasksServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Gate::policy(Task::class, TaskPolicy::class);
        Gate::policy(ResidentRequest::class, ResidentRequestPolicy::class);
        Gate::policy(TaskAttachment::class, TaskEntryPolicy::class);
        Gate::policy(TaskComment::class, TaskEntryPolicy::class);
        Gate::policy(TaskCategory::class, CatalogPolicy::class);
        Gate::policy(Location::class, CatalogPolicy::class);
        Gate::policy(RecurringTask::class, RecurringTaskPolicy::class);

        Event::listen(CondominiumCreated::class, CreateDefaultCatalogs::class);

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(__DIR__.'/Http/routes.php');
            Route::middleware(['api', 'auth:sanctum', 'throttle:api', 'condominium.api'])
                ->prefix('api/v1')->name('api.v1.')
                ->group(__DIR__.'/Http/api.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([NotifyDueTasksCommand::class, GenerateRecurringTasksCommand::class]);
        }

        $navigation = $this->app->make(Navigation::class);
        $navigation->section('tasks', __('Mantenimiento'), order: 27);
        $navigation->add(new NavigationItem('tasks', __('Tareas'), 'condominium.tasks.board', 'list-checks', order: 10));
        $navigation->add(new NavigationItem('tasks', __('Solicitudes'), 'condominium.requests.index', 'message-square-warning', order: 20));
        $navigation->add(new NavigationItem('tasks', __('Reporte de mantenimiento'), 'condominium.tasks.report', 'bar-chart', order: 80));
        $navigation->add(new NavigationItem('tasks', __('Categorías y ubicaciones'), 'condominium.tasks.catalogs', 'tags', order: 90));

        // RE1: en el panel, las vencidas para quien ve todas las tareas y las solicitudes para quien las atiende.
        $dashboard = $this->app->make(Dashboard::class);
        $dashboard->register(fn (User $user): bool => Gate::forUser($user)->allows('viewAll', Task::class), fn (): array => $this->app->make(TaskIndicators::class)->overdue());
        $dashboard->register(fn (User $user): bool => Gate::forUser($user)->allows('viewAny', ResidentRequest::class), fn (): array => $this->app->make(TaskIndicators::class)->requests());

        // Se exportan todas: quien ve solo las asignadas no exporta.
        $this->app->make(ExportRegistry::class)->register(
            'tasks.tasks',
            fn (User $user): bool => Gate::forUser($user)->allows('viewAll', Task::class),
            fn (array $params) => new TaskList(Request::create('/', 'GET', $params)),
        );
        $this->app->make(ExportRegistry::class)->register(
            'tasks.report',
            fn (User $user): bool => Gate::forUser($user)->allows('viewAll', Task::class),
            fn (array $params) => new TaskReportList(Request::create('/', 'GET', $params)),
        );
    }
}
