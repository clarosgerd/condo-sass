<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tasks\Actions\AddComment;
use App\Modules\Tasks\Actions\ArchiveRequest;
use App\Modules\Tasks\Actions\ChangeTaskStatus;
use App\Modules\Tasks\Actions\ConvertRequest;
use App\Modules\Tasks\Actions\EnsureDefaultCatalogs;
use App\Modules\Tasks\Actions\LinkRequest;
use App\Modules\Tasks\Actions\SaveTask;
use App\Modules\Tasks\Actions\SendRequest;
use App\Modules\Tasks\Enums\TaskPriority;
use App\Modules\Tasks\Enums\TaskStatus;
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

/*
 * T3 (TAR-11): a quién le llega cada aviso de tareas y solicitudes, y qué dice.
 */

beforeEach(function () {
    Notification::fake();
    // En La Paz todavía es 16; en UTC ya es 17.
    $this->travelTo(CarbonImmutable::parse('2026-12-16 21:00', 'America/La_Paz')->utc());
    [$this->a, $this->b] = Condominium::factory()->count(2)->sequence(['name' => 'Torres del Sur'], ['name' => 'Otro'])->create(['timezone' => 'America/La_Paz']);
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
    $this->send = fn (User $user, string $title = 'Se trabó el ascensor', string $category = 'Ascensores') => ($this->in)(fn () => app(SendRequest::class)->handle([
        'title' => $title, 'description' => null, 'category_id' => TaskCategory::query()->where('name', $category)->sole()->id, 'location_id' => null,
    ], $user->id));
    $this->admin = ($this->member)(CondominiumRole::Admin);
    $this->worker = ($this->member)(CondominiumRole::Maintenance);
    // Los títulos de los avisos que recibió, en orden.
    $this->got = fn (User $user): array => Notification::sent($user, TaskNotice::class)->map(fn (TaskNotice $notice) => $notice->title)->all();
});

it('avisa a quien se le asigna una tarea, y no de nuevo si se edita otra cosa', function () {
    $task = ($this->task)(['assignee_id' => $this->worker->id, 'due_date' => CarbonImmutable::parse('2026-12-20')]);
    $body = ['title' => 'Otro título', 'priority' => 'low', 'category_id' => $task->category_id, 'assignee_id' => $this->worker->id];
    ($this->login)($this->admin)->put("/condominio/tareas/{$task->id}", $body)->assertRedirect();

    expect(($this->got)($this->worker))->toBe(['te asignaron una tarea'])->and(($this->got)($this->admin))->toBe([]);
    $mail = Notification::sent($this->worker, TaskNotice::class)->first()->toMail($this->worker);
    expect($mail->subject)->toBe('Torres del Sur: te asignaron una tarea')
        ->and($mail->introLines)->toBe(['Tarea 001: El ascensor no funciona.', 'Para el 20/12/2026.'])
        ->and($mail->actionUrl)->toEndWith("/condominio/tareas/{$task->id}");

    $other = ($this->member)(CondominiumRole::Maintenance);
    $this->put("/condominio/tareas/{$task->id}", [...$body, 'assignee_id' => $other->id])->assertRedirect();
    expect(($this->got)($other))->toBe(['te asignaron una tarea'])->and(($this->got)($this->worker))->toHaveCount(1);
});

it('avisa a la administración cuando queda en revisión, y los comentarios a los demás', function () {
    $task = ($this->task)(['assignee_id' => $this->worker->id]);
    $board = ($this->member)(CondominiumRole::Board);

    ($this->login)($this->worker)->put("/condominio/tareas/{$task->id}/estado", ['status' => 'in_progress']);
    $this->put("/condominio/tareas/{$task->id}/estado", ['status' => 'in_review']);
    $this->post("/condominio/tareas/{$task->id}/comentarios", ['body' => 'Listo, quedó andando.']);
    ($this->login)($this->admin)->post("/condominio/tareas/{$task->id}/comentarios", ['body' => 'Gracias']);

    expect(($this->got)($this->admin))->toBe(['una tarea espera tu revisión', 'comentario en la tarea 001'])
        ->and(($this->got)($this->worker))->toBe(['te asignaron una tarea', 'comentario en la tarea 001'])
        ->and(($this->got)($board))->toBe([]);
});

it('quien envió una solicitud se entera de que la aceptaron y de que se resolvió', function () {
    $owner = ($this->member)(CondominiumRole::Owner);
    $request = ($this->send)($owner);
    $notice = Notification::sent($this->admin, TaskNotice::class)->sole();
    expect($notice->title)->toBe('solicitud nueva')
        ->and(json_encode([$notice->toMail($this->admin)->toArray(), $notice->toPush($this->admin)->toArray()]))->not->toContain($owner->name);

    $task = ($this->in)(fn () => app(ConvertRequest::class)->handle($request, [
        'title' => 'Ascensor', 'description' => null, 'priority' => TaskPriority::High, 'category_id' => $request->category_id,
        'location_id' => null, 'assignee_id' => null, 'due_date' => null, 'notes' => null,
    ], $this->admin->id));
    // Pasarla a otra tarea no es una respuesta nueva.
    $other = ($this->task)();
    ($this->in)(fn () => app(LinkRequest::class)->handle($request->fresh(), $other, $this->admin->id));
    ($this->in)(fn () => app(ChangeTaskStatus::class)->handle($task, TaskStatus::Done, $this->admin->id));
    expect(($this->got)($owner))->toBe(['aceptaron tu solicitud']);

    ($this->in)(fn () => app(ChangeTaskStatus::class)->handle($other, TaskStatus::Done, $this->admin->id));
    expect(($this->got)($owner))->toBe(['aceptaron tu solicitud', 'se resolvió tu solicitud']);
});

it('al archivarla le llega el motivo; si dejó el condominio, no', function () {
    [$owner, $gone] = [($this->member)(CondominiumRole::Owner), ($this->member)(CondominiumRole::Tenant)];
    [$request, $old] = [($this->send)($owner), ($this->send)($gone)];
    Membership::query()->where('user_id', $gone->id)->update(['status' => Membership::STATUS_INACTIVE]);

    foreach ([$request, $old] as $item) {
        ($this->in)(fn () => app(ArchiveRequest::class)->handle($item, 'Es de cada departamento.', $this->admin->id));
    }

    expect(Notification::sent($owner, TaskNotice::class)->sole()->lines)->toBe(['«Se trabó el ascensor»', 'Motivo: Es de cada departamento.'])
        ->and(($this->got)($gone))->toBe([]);
});

it('avisa una vez de lo que vence mañana o ya venció, y de nuevo si cambia la fecha', function () {
    $due = fn (string $date, ?User $user = null) => ($this->task)(['due_date' => CarbonImmutable::parse($date), 'assignee_id' => $user?->id]);
    $late = $due('2026-12-15', $this->worker);
    $due('2026-12-17', $this->worker);
    $due('2026-12-18', $this->worker);
    $due('2026-12-16');
    ($this->in)(fn () => app(ChangeTaskStatus::class)->handle(Task::query()->findOrFail($due('2026-12-15', $this->worker)->id), TaskStatus::Done));
    Notification::fake();

    $this->artisan('tareas:avisar-vencimientos')->assertSuccessful();
    $this->artisan('tareas:avisar-vencimientos')->assertSuccessful();

    expect(($this->got)($this->worker))->toBe(['2 tareas por vencer'])
        ->and(Notification::sent($this->worker, TaskNotice::class)->sole()->lines)->toBe([
            'Tarea 001: El ascensor no funciona. Venció el 15/12/2026.', 'Tarea 002: El ascensor no funciona. Vence el 17/12/2026.',
        ])
        ->and(($this->got)($this->admin))->toBe(['una tarea por vencer']);

    ($this->in)(fn () => $late->fresh()->fill(['due_date' => '2026-12-17'])->save());
    $this->artisan('tareas:avisar-vencimientos')->assertSuccessful();
    expect(($this->got)($this->worker))->toBe(['2 tareas por vencer', 'una tarea por vencer']);
});

it('un comentario no avisa a otro condominio', function () {
    $foreignAdmin = ($this->member)(CondominiumRole::Admin, $this->b);
    $task = ($this->task)();
    ($this->in)(fn () => app(AddComment::class)->handle($task, 'Hola', null));

    expect(($this->got)($foreignAdmin))->toBe([])->and(($this->got)($this->admin))->toBe(['comentario en la tarea 001']);
});
