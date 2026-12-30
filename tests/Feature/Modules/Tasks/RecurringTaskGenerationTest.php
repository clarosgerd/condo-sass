<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tasks\Actions\ArchiveTask;
use App\Modules\Tasks\Actions\DeleteTask;
use App\Modules\Tasks\Actions\EnsureDefaultCatalogs;
use App\Modules\Tasks\Actions\PauseRecurringTask;
use App\Modules\Tasks\Actions\SaveRecurringTask;
use App\Modules\Tasks\Actions\SaveTask;
use App\Modules\Tasks\Enums\RecurrenceFrequency;
use App\Modules\Tasks\Enums\TaskPriority;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\RecurringTask;
use App\Modules\Tasks\Models\RecurringTaskRun;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tasks\Notifications\TaskNotice;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Membership;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * RC2 (TAR-12): las recurrentes crean sus tareas solas, con anticipación, una vez por fecha.
 */

beforeEach(function () {
    Notification::fake();
    $this->at = fn (string $when) => $this->travelTo(CarbonImmutable::parse($when, 'America/La_Paz')->utc());
    // Jueves 24 de diciembre, de noche en La Paz (en UTC ya es viernes).
    ($this->at)('2026-12-24 21:00');
    [$this->a, $this->b] = Condominium::factory()->count(2)->create(['timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => app(TenantContext::class)->run(($condominium ?? $this->a)->id, $callback);
    foreach ([$this->a, $this->b] as $condominium) {
        app(EnsureDefaultCatalogs::class)->handle($condominium->id);
    }
    $this->worker = User::factory()->create();
    app(AddMember::class)->handle($this->a, $this->worker, CondominiumRole::Maintenance);
    $this->rule = fn (array $overrides = [], ?Condominium $condominium = null) => ($this->in)(fn () => app(SaveRecurringTask::class)->handle(null, [
        'title' => 'Limpieza de tanques', 'description' => 'Con el técnico de siempre', 'priority' => TaskPriority::High,
        'category_id' => TaskCategory::query()->where('name', 'Otros')->sole()->id, 'location_id' => null,
        'assignee_id' => null, 'notes' => 'Llamar un día antes', 'is_public' => true,
        'frequency' => RecurrenceFrequency::Monthly, 'interval' => 1, 'weekdays' => [], 'month_day' => 31,
        'starts_on' => CarbonImmutable::parse('2026-12-01'), 'ends_on' => null, 'lead_days' => 5, ...$overrides,
    ]), $condominium);
    $this->run = fn () => $this->artisan('tareas:generar-recurrentes')->assertSuccessful();
    $this->tasks = fn (?Condominium $condominium = null) => ($this->in)(fn () => Task::query()->orderBy('number')->get(), $condominium);
});

it('crea la tarea con los días de anticipación, con la fecha de la ocurrencia, una sola vez', function () {
    ($this->rule)(['assignee_id' => $this->worker->id]);

    // El 31 todavía está a 7 días: faltan más de 5.
    ($this->run)();
    expect(($this->tasks)())->toHaveCount(0);

    ($this->at)('2026-12-26 06:00');
    ($this->run)();
    ($this->run)();
    $task = ($this->tasks)()->sole();

    expect($task->only(['title', 'description', 'notes', 'is_public', 'assignee_id']))->toBe([
        'title' => 'Limpieza de tanques', 'description' => 'Con el técnico de siempre', 'notes' => 'Llamar un día antes',
        'is_public' => true, 'assignee_id' => $this->worker->id,
    ])
        ->and($task->priority)->toBe(TaskPriority::High)
        ->and($task->status)->toBe(TaskStatus::New)
        ->and($task->due_date?->toDateString())->toBe('2026-12-31')
        ->and($task->created_by)->toBeNull()
        // Al responsable se le avisa como a cualquier asignación.
        ->and(Notification::sent($this->worker, TaskNotice::class)->sole()->title)->toBe('te asignaron una tarea');

    // Enero tiene 31: se crea el 26; febrero no, va el 28 y se crea el 23.
    ($this->at)('2027-01-26 06:00');
    ($this->run)();
    ($this->at)('2027-02-23 06:00');
    ($this->run)();
    expect(($this->tasks)()->map(fn (Task $task) => $task->due_date?->toDateString())->all())->toBe(['2026-12-31', '2027-01-31', '2027-02-28']);
});

it('se crea aunque la anterior siga abierta, y cada condominio con su número', function () {
    ($this->rule)(['frequency' => RecurrenceFrequency::Daily, 'month_day' => null, 'lead_days' => 0]);
    ($this->rule)(['frequency' => RecurrenceFrequency::Daily, 'month_day' => null, 'lead_days' => 0,
        'category_id' => ($this->in)(fn () => TaskCategory::query()->where('name', 'Otros')->sole()->id, $this->b)], $this->b);
    ($this->in)(fn () => app(SaveTask::class)->handle(null, [
        'title' => 'Una tarea a mano', 'description' => null, 'priority' => TaskPriority::Low,
        'category_id' => TaskCategory::query()->where('name', 'Otros')->sole()->id,
        'location_id' => null, 'assignee_id' => null, 'due_date' => null, 'notes' => null,
    ]));

    ($this->run)();
    ($this->at)('2026-12-25 06:00');
    ($this->run)();

    expect(($this->tasks)()->map(fn (Task $task) => [$task->number, $task->due_date?->toDateString()])->all())
        ->toBe([[1, null], [2, '2026-12-24'], [3, '2026-12-25']])
        ->and(($this->tasks)($this->b)->pluck('number')->all())->toBe([1, 2]);
});

it('de los días en que no corrió crea solo la última; lo de antes de crearla, nada', function () {
    // Arranca el 1.º de diciembre, pero se crea el 24: lo de antes no se crea.
    ($this->rule)(['frequency' => RecurrenceFrequency::Weekly, 'weekdays' => [1, 4], 'month_day' => null, 'lead_days' => 1]);

    ($this->run)();
    // Hoy jueves 24; con un día de anticipación, nada más (el viernes no toca).
    expect(($this->tasks)()->map(fn (Task $task) => $task->due_date?->toDateString())->all())->toBe(['2026-12-24']);

    // No corrió del 25 al 7: se perdieron el lunes 28, el jueves 31 y el lunes 4. Solo el 4, más el jueves 7.
    ($this->at)('2027-01-07 06:00');
    ($this->run)();
    expect(($this->tasks)()->map(fn (Task $task) => $task->due_date?->toDateString())->all())->toBe(['2026-12-24', '2027-01-04', '2027-01-07']);
});

it('pausada no crea; al reactivarla no crea lo que tocaba mientras estuvo pausada', function () {
    $rule = ($this->rule)(['frequency' => RecurrenceFrequency::Daily, 'month_day' => null, 'lead_days' => 0]);
    ($this->run)();
    ($this->in)(fn () => app(PauseRecurringTask::class)->handle($rule));

    ($this->at)('2026-12-28 06:00');
    ($this->run)();
    expect(($this->tasks)())->toHaveCount(1);

    ($this->at)('2026-12-30 06:00');
    ($this->in)(fn () => app(PauseRecurringTask::class)->handle($rule, pause: false));
    ($this->run)();
    expect(($this->tasks)()->map(fn (Task $task) => $task->due_date?->toDateString())->all())->toBe(['2026-12-24', '2026-12-30']);
});

it('una tarea borrada no vuelve; copia la regla aunque la categoría se haya desactivado', function () {
    ($this->rule)(['frequency' => RecurrenceFrequency::Daily, 'month_day' => null, 'lead_days' => 0, 'assignee_id' => $this->worker->id]);
    ($this->run)();
    $task = ($this->tasks)()->sole();
    ($this->in)(function () use ($task) {
        app(ArchiveTask::class)->handle($task);
        app(DeleteTask::class)->handle($task->refresh());
    });

    ($this->run)();
    expect(($this->tasks)())->toHaveCount(0)
        ->and(($this->in)(fn () => RecurringTaskRun::query()->sole()->only(['occurs_on', 'task_id'])))->toMatchArray(['task_id' => null]);

    // La categoría se desactiva y el responsable deja el puesto.
    ($this->in)(fn () => TaskCategory::query()->where('name', 'Otros')->update(['is_active' => false]));
    Membership::query()->where('user_id', $this->worker->id)->update(['status' => Membership::STATUS_INACTIVE]);
    ($this->at)('2026-12-25 06:00');
    ($this->run)();

    expect(($this->tasks)()->sole()->only(['assignee_id', 'category_id']))->toBe([
        'assignee_id' => null, 'category_id' => ($this->in)(fn () => TaskCategory::query()->where('name', 'Otros')->sole()->id),
    ]);
});

it('la tarea dice de qué recurrente salió y la lista muestra la última creada', function () {
    ($this->rule)(['frequency' => RecurrenceFrequency::Daily, 'month_day' => null, 'lead_days' => 0]);
    ($this->run)();
    $task = ($this->tasks)()->sole();
    $login = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->a, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->a->id]);
    };
    $recurring = ($this->in)(fn () => RecurringTask::query()->sole());

    $login(CondominiumRole::Admin)->get("/condominio/tareas/{$task->id}")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('task.recurring', ['label' => 'R001 · Limpieza de tanques', 'id' => $recurring->id]));
    // El directorio lo ve, sin el enlace para editarla.
    $login(CondominiumRole::Board)->get("/condominio/tareas/{$task->id}")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('task.recurring.id', null));
    $login(CondominiumRole::Admin)->get('/condominio/tareas/recurrentes')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('recurring.0.last', ['occurs_on' => '2026-12-24', 'task_id' => $task->id, 'task_number' => $task->label()]));
});
