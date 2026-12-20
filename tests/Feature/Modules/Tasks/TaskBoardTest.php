<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tasks\Actions\ArchiveTask;
use App\Modules\Tasks\Actions\ChangeTaskStatus;
use App\Modules\Tasks\Actions\DeleteTask;
use App\Modules\Tasks\Actions\EnsureDefaultCatalogs;
use App\Modules\Tasks\Actions\SaveTask;
use App\Modules\Tasks\Enums\TaskPriority;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tasks\Support\TaskBoard;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * R3 y S3 (TAR-01, TAR-08, TAR-09): el tablero por estado, y archivar, restaurar y borrar.
 */

beforeEach(function () {
    // En La Paz todavía es 16; en UTC ya es 17.
    $this->travelTo(CarbonImmutable::parse('2026-12-16 21:00', 'America/La_Paz')->utc());
    [$this->a, $this->b] = Condominium::factory()->count(2)->create(['timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => app(TenantContext::class)->run(($condominium ?? $this->a)->id, $callback);
    foreach ([$this->a, $this->b] as $condominium) {
        app(EnsureDefaultCatalogs::class)->handle($condominium->id);
    }
    $this->member = function (CondominiumRole $role, ?Condominium $condominium = null) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($condominium ?? $this->a, $user, $role);

        return $user;
    };
    $this->login = fn (User $user) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->a->id]);
    $this->as = fn (CondominiumRole $role) => ($this->login)(($this->member)($role));
    $this->category = fn (string $name = 'Ascensores', ?Condominium $condominium = null) => ($this->in)(fn () => TaskCategory::query()->where('name', $name)->sole(), $condominium);
    $this->task = fn (array $overrides = [], TaskStatus $status = TaskStatus::New, ?Condominium $condominium = null) => ($this->in)(fn () => app(ChangeTaskStatus::class)->handle(
        app(SaveTask::class)->handle(null, [
            'title' => 'El ascensor no funciona', 'description' => null, 'priority' => TaskPriority::Medium,
            'category_id' => TaskCategory::query()->where('name', 'Ascensores')->sole()->id,
            'location_id' => null, 'assignee_id' => null, 'due_date' => null, 'notes' => null, ...$overrides,
        ]), $status), $condominium);
});

it('agrupa por estado, primero lo que vence antes, y marca vencidas y próximas', function () {
    $day = fn (string $date) => ['due_date' => CarbonImmutable::parse($date)];
    ($this->task)(['title' => 'Sin fecha']);
    ($this->task)(['title' => 'Lejos', ...$day('2026-12-20')]);
    ($this->task)(['title' => 'Pronto', ...$day('2026-12-19')]);
    ($this->task)(['title' => 'Vencida', ...$day('2026-12-15')]);
    ($this->task)(['title' => 'Cerrada', ...$day('2026-12-15')], TaskStatus::Done);
    ($this->task)(['title' => 'Ajena'], condominium: $this->b);

    ($this->as)(CondominiumRole::Admin)->get('/condominio/tareas/tablero')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('condominium/tasks/board')
        ->has('columns', 4)
        ->where('columns.0.status', 'new')->where('columns.0.total', 4)
        ->where('columns.0.tasks', fn ($tasks) => $tasks->pluck('title')->all() === ['Vencida', 'Pronto', 'Lejos', 'Sin fecha']
            && $tasks->pluck('overdue')->all() === [true, false, false, false]
            && $tasks->pluck('due_soon')->all() === [false, true, false, false])
        ->where('columns.1.total', 0)
        ->where('columns.3.tasks.0.title', 'Cerrada')->where('columns.3.tasks.0.overdue', false));
});

it('las finalizadas hace más de dos semanas quedan solo en la lista', function () {
    ($this->task)([], TaskStatus::Done);
    $this->travel(TaskBoard::DONE_DAYS + 1)->days();
    $admin = ($this->as)(CondominiumRole::Admin);

    $admin->get('/condominio/tareas/tablero')->assertInertia(fn (Assert $page) => $page->where('columns.3.total', 0));
    $admin->get('/condominio/tareas?status=done')->assertInertia(fn (Assert $page) => $page->has('tasks.data', 1));
});

it('ofrece el paso que cada uno puede dar, y vuelve al tablero', function () {
    $worker = ($this->member)(CondominiumRole::Maintenance);
    $task = ($this->task)(['assignee_id' => $worker->id]);
    ($this->task)();
    $next = function ($as, int $column): mixed {
        $found = null;
        $as->get('/condominio/tareas/tablero')->assertOk()->assertInertia(function (Assert $page) use (&$found, $column) {
            $found = $page->toArray()['props']['columns'][$column]['tasks'][0]['next']['value'] ?? null;
        });

        return $found;
    };

    $as = ($this->login)($worker);
    expect($next($as, 0))->toBe('in_progress');
    // Solo las suyas, aunque pida las de todos.
    $as->get('/condominio/tareas/tablero?assignee=none')->assertInertia(fn (Assert $page) => $page->where('columns.0.total', 0)->where('assignees', []));

    $as->from('/condominio/tareas/tablero')->put("/condominio/tareas/{$task->id}/estado", ['status' => 'in_review'])->assertRedirect('/condominio/tareas/tablero');
    expect($next($as, 2))->toBeNull()
        ->and($next(($this->as)(CondominiumRole::Admin), 2))->toBe('done')
        ->and($next(($this->as)(CondominiumRole::Board), 2))->toBeNull();

    ($this->as)(CondominiumRole::Owner)->get('/condominio/tareas/tablero')->assertForbidden();
});

it('archivar la saca del tablero y de la lista, y restaurarla la devuelve como estaba', function () {
    $worker = ($this->member)(CondominiumRole::Maintenance);
    $task = ($this->task)(['assignee_id' => $worker->id], TaskStatus::InProgress);
    $admin = ($this->as)(CondominiumRole::Admin);

    $admin->post("/condominio/tareas/{$task->id}/archivar")->assertRedirect("/condominio/tareas/{$task->id}");
    expect($task->fresh()->isArchived())->toBeTrue();
    $admin->get('/condominio/tareas/tablero')->assertInertia(fn (Assert $page) => $page->where('columns.1.total', 0));
    $admin->get('/condominio/tareas?status=all')->assertInertia(fn (Assert $page) => $page->has('tasks.data', 0));
    $admin->get('/condominio/tareas?status=archived')->assertInertia(fn (Assert $page) => $page->has('tasks.data', 1));
    $admin->get("/condominio/tareas/{$task->id}")->assertInertia(fn (Assert $page) => $page
        ->where('can.update', false)->where('can.manage_archived', true)->where('statuses', []));

    // Archivada no se cambia.
    $admin->get("/condominio/tareas/{$task->id}/editar")->assertForbidden();
    $admin->put("/condominio/tareas/{$task->id}/estado", ['status' => 'done'])->assertForbidden();
    ($this->login)($worker)->put("/condominio/tareas/{$task->id}/estado", ['status' => 'in_review'])->assertForbidden();

    ($this->as)(CondominiumRole::Admin)->post("/condominio/tareas/{$task->id}/restaurar")->assertRedirect();
    expect($task->fresh()->isArchived())->toBeFalse()->and($task->fresh()->status)->toBe(TaskStatus::InProgress);
});

it('solo se borra una archivada, solo la administración, y su número no se repite', function () {
    $worker = ($this->member)(CondominiumRole::Maintenance);
    $task = ($this->task)(['assignee_id' => $worker->id]);
    $admin = ($this->as)(CondominiumRole::Admin);

    $admin->delete("/condominio/tareas/{$task->id}")->assertForbidden();
    expect(fn () => ($this->in)(fn () => app(DeleteTask::class)->handle($task)))->toThrow(ValidationException::class);

    foreach ([($this->login)($worker), ($this->as)(CondominiumRole::Board)] as $other) {
        $other->post("/condominio/tareas/{$task->id}/archivar")->assertForbidden();
    }
    ($this->in)(fn () => app(ArchiveTask::class)->handle($task));
    ($this->login)($worker)->delete("/condominio/tareas/{$task->id}")->assertForbidden();

    ($this->as)(CondominiumRole::Admin)->delete("/condominio/tareas/{$task->id}")->assertRedirect('/condominio/tareas?status=archived');
    expect(($this->in)(fn () => Task::query()->exists()))->toBeFalse()->and(($this->task)()->number)->toBe(2);
});

it('no se archiva ni se borra la de otro condominio', function () {
    $task = ($this->task)(condominium: $this->b);
    $admin = ($this->as)(CondominiumRole::Admin);

    $admin->post("/condominio/tareas/{$task->id}/archivar")->assertNotFound();
    $admin->post("/condominio/tareas/{$task->id}/restaurar")->assertNotFound();
    $admin->delete("/condominio/tareas/{$task->id}")->assertNotFound();
});
