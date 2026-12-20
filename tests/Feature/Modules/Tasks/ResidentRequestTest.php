<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tasks\Actions\AddAttachment;
use App\Modules\Tasks\Actions\ArchiveRequest;
use App\Modules\Tasks\Actions\ArchiveTask;
use App\Modules\Tasks\Actions\ChangeTaskStatus;
use App\Modules\Tasks\Actions\DeleteTask;
use App\Modules\Tasks\Actions\EnsureDefaultCatalogs;
use App\Modules\Tasks\Actions\LinkRequest;
use App\Modules\Tasks\Actions\SaveTask;
use App\Modules\Tasks\Actions\SendRequest;
use App\Modules\Tasks\Enums\TaskPriority;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\ResidentRequest;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Audit\Activity;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * T1 y T2 (TAR-06, TAR-07, TAR-10): solicitudes de los residentes, cómo se responden, y qué ven de
 * las tareas públicas.
 */

beforeEach(function () {
    Storage::fake('local');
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
    $this->send = fn (User $user, string $title = 'Se trabó el ascensor', string $category = 'Ascensores') => ($this->in)(fn () => app(SendRequest::class)->handle([
        'title' => $title, 'description' => null, 'category_id' => TaskCategory::query()->where('name', $category)->sole()->id, 'location_id' => null,
    ], $user->id));
});

it('un residente envía una solicitud con foto, y otro residente no la ve', function () {
    $owner = ($this->member)(CondominiumRole::Owner);
    $category = ($this->category)();

    ($this->login)($owner)->post('/condominio/solicitudes', ['title' => ' Se trabó ', 'category_id' => $category->id])->assertRedirect();
    $request = ($this->in)(fn () => ResidentRequest::query()->sole());
    expect($request->title)->toBe('Se trabó')->and($request->user_id)->toBe($owner->id);

    $url = "/condominio/solicitudes/{$request->id}";
    $this->post("{$url}/adjuntos", ['file' => UploadedFile::fake()->image('foto.jpg')])->assertRedirect($url);
    $file = ($this->in)(fn () => $request->attachments()->sole());
    $this->get($url)->assertInertia(fn (Assert $page) => $page->component('condominium/requests/show')
        ->where('request.status_label', 'Enviada')->has('attachments', 1)->where('attachments.0.can_delete', true)->where('can.attach', true));
    $this->get("{$url}/adjuntos/{$file->id}")->assertOk();

    ($this->as)(CondominiumRole::Tenant)->get('/condominio/solicitudes')->assertOk()->assertInertia(fn (Assert $page) => $page->has('requests.data', 0));
    foreach ([$url, "{$url}/adjuntos/{$file->id}", "/condominio/tareas/solicitudes/{$request->id}", '/condominio/tareas/solicitudes'] as $private) {
        $this->get($private)->assertForbidden();
    }
    $this->delete("{$url}/adjuntos/{$file->id}")->assertForbidden();
});

it('envían los residentes y el guardia; la administración crea tareas', function () {
    $body = ['title' => 'Portón', 'category_id' => ($this->category)()->id];

    foreach ([CondominiumRole::Guard, CondominiumRole::Tenant] as $role) {
        ($this->as)($role)->post('/condominio/solicitudes', $body)->assertRedirect();
    }
    foreach ([CondominiumRole::Admin, CondominiumRole::Maintenance, CondominiumRole::Accountant] as $role) {
        ($this->as)($role)->post('/condominio/solicitudes', $body)->assertForbidden();
    }
});

it('no acepta una categoría de otro condominio ni desactivada', function () {
    $foreign = ($this->category)(condominium: $this->b);
    $off = ($this->category)('Ruidos');
    ($this->in)(fn () => $off->fill(['is_active' => false])->save());
    $owner = ($this->as)(CondominiumRole::Owner);

    foreach ([$foreign, $off] as $category) {
        $owner->post('/condominio/solicitudes', ['title' => 'X', 'category_id' => $category->id])->assertSessionHasErrors('category_id');
    }
});

it('de las tareas públicas se ve en qué están, y nada más', function () {
    ($this->task)(['title' => 'Pública', 'is_public' => true, 'notes' => 'Llamar a Pedro'], TaskStatus::InProgress);
    ($this->task)(['title' => 'Privada']);
    ($this->task)(['title' => 'Terminada', 'is_public' => true], TaskStatus::Done);
    $archived = ($this->task)(['title' => 'Archivada', 'is_public' => true]);
    ($this->in)(fn () => app(ArchiveTask::class)->handle($archived));
    ($this->task)(['title' => 'Ajena', 'is_public' => true], condominium: $this->b);
    $owner = ($this->as)(CondominiumRole::Owner);

    $owner->get('/condominio/solicitudes')->assertInertia(fn (Assert $page) => $page
        ->where('tasks', fn ($tasks) => $tasks->pluck('title')->all() === ['Pública', 'Terminada']
            && array_keys($tasks[0]) === ['id', 'title', 'category_id', 'category', 'location', 'status', 'status_label', 'created_at']));
    $owner->get('/condominio/solicitudes/crear')->assertInertia(fn (Assert $page) => $page
        ->where('tasks', fn ($tasks) => $tasks->pluck('title')->all() === ['Pública']));
});

it('la administración convierte una solicitud en tarea, y quien la envió ve cómo avanza', function () {
    $owner = ($this->member)(CondominiumRole::Owner);
    $request = ($this->send)($owner);
    $admin = ($this->as)(CondominiumRole::Admin);

    $admin->get('/condominio/tareas/tablero')->assertInertia(fn (Assert $page) => $page->where('pending', 1));
    $admin->get("/condominio/tareas/crear?solicitud={$request->id}")->assertInertia(fn (Assert $page) => $page->where('request.title', 'Se trabó el ascensor'));
    $body = ['title' => 'Ascensor trabado', 'priority' => 'high', 'category_id' => $request->category_id, 'is_public' => true, 'request_id' => $request->id];
    $admin->post('/condominio/tareas', $body)->assertRedirect();

    $task = ($this->in)(fn () => Task::query()->sole());
    expect($task->number)->toBe(1)->and($task->is_public)->toBeTrue()->and($request->fresh()->task_id)->toBe($task->id);

    // Una segunda vez no crea otra tarea.
    $admin->post('/condominio/tareas', $body)->assertSessionHasErrors('title');
    $admin->get("/condominio/tareas/crear?solicitud={$request->id}")->assertNotFound();

    $label = function () use ($owner, $request): string {
        $found = '';
        ($this->login)($owner)->get("/condominio/solicitudes/{$request->id}")->assertInertia(function (Assert $page) use (&$found) {
            $found = $page->toArray()['props']['request']['status_label'];
        });

        return $found;
    };
    expect($label())->toBe('Aceptada');
    ($this->in)(fn () => app(ChangeTaskStatus::class)->handle($task, TaskStatus::InReview));
    expect($label())->toBe('En proceso');
    ($this->in)(fn () => app(ChangeTaskStatus::class)->handle($task, TaskStatus::Done));
    expect($label())->toBe('Resuelta');
    ($this->login)($owner)->post("/condominio/solicitudes/{$request->id}/adjuntos", ['file' => UploadedFile::fake()->image('f.png')])->assertForbidden();
});

it('varias solicitudes se unen a la misma tarea, y solo la administración ve quién las envió', function () {
    $worker = ($this->member)(CondominiumRole::Maintenance);
    $task = ($this->task)(['assignee_id' => $worker->id]);
    $owner = ($this->member)(CondominiumRole::Owner);
    $requests = [($this->send)($owner), ($this->send)(($this->member)(CondominiumRole::Tenant))];
    $file = ($this->in)(fn () => app(AddAttachment::class)->handle($requests[0], UploadedFile::fake()->image('f.png'), 'f.png', $owner->id));
    $fileUrl = "/condominio/solicitudes/{$requests[0]->id}/adjuntos/{$file->id}";

    ($this->login)($worker)->get($fileUrl)->assertForbidden();
    $admin = ($this->as)(CondominiumRole::Admin);
    foreach ($requests as $request) {
        $admin->put("/condominio/tareas/solicitudes/{$request->id}/tarea", ['task_id' => $task->id])->assertRedirect();
    }
    $admin->get("/condominio/tareas/solicitudes/{$requests[0]->id}")->assertInertia(fn (Assert $page) => $page->where('request.user', $owner->name));
    $admin->get("/condominio/tareas/{$task->id}")->assertInertia(fn (Assert $page) => $page->has('requests', 2)->where('requests.0.user', $owner->name));

    foreach ([($this->login)($worker), ($this->as)(CondominiumRole::Board)] as $other) {
        $other->get("/condominio/tareas/{$task->id}")->assertOk()->assertDontSee($owner->name, false)->assertInertia(fn (Assert $page) => $page
            ->has('requests', 2)->where('requests.0.user', null)->has('requests.0.attachments', 1)->where('requests.0.attachments.0.user', null));
        $other->get($fileUrl)->assertOk();
    }
    $board = ($this->as)(CondominiumRole::Board);
    $board->get("/condominio/tareas/solicitudes/{$requests[0]->id}")->assertOk()->assertDontSee($owner->name, false);
    $board->get('/condominio/tareas/solicitudes?status=all')->assertOk()->assertDontSee($owner->name, false);
    $board->put("/condominio/tareas/solicitudes/{$requests[0]->id}/tarea", ['task_id' => $task->id])->assertForbidden();
    $board->post("/condominio/tareas/solicitudes/{$requests[0]->id}/archivar", ['reason' => 'No'])->assertForbidden();

    // Tampoco por la auditoría, que lee el directorio.
    expect(Activity::query()->where('causer_id', $owner->id)->exists())->toBeFalse();
});

it('archivar pide un motivo, que lee quien la envió, y después se puede retomar', function () {
    $owner = ($this->member)(CondominiumRole::Owner);
    $request = ($this->send)($owner);
    $url = "/condominio/tareas/solicitudes/{$request->id}";
    $admin = ($this->as)(CondominiumRole::Admin);

    $admin->post("{$url}/archivar", ['reason' => ' '])->assertSessionHasErrors('reason');
    $admin->post("{$url}/archivar", ['reason' => 'Le toca a cada departamento.'])->assertRedirect($url);
    ($this->login)($owner)->get("/condominio/solicitudes/{$request->id}")->assertInertia(fn (Assert $page) => $page
        ->where('request.status_label', 'Cerrada')->where('request.archive_reason', 'Le toca a cada departamento.')->where('can.attach', false));

    $task = ($this->task)();
    ($this->in)(fn () => app(LinkRequest::class)->handle($request->fresh(), $task, null));
    expect($request->fresh()->archived_at)->toBeNull()
        ->and(fn () => ($this->in)(fn () => app(ArchiveRequest::class)->handle($request->fresh(), 'No', null)))->toThrow(ValidationException::class);
});

it('no se une a una tarea archivada ni de otro condominio, y si la tarea se borra vuelve a estar pendiente', function () {
    $request = ($this->send)(($this->member)(CondominiumRole::Owner));
    $foreign = ($this->task)(condominium: $this->b);
    $task = ($this->task)();
    $url = "/condominio/tareas/solicitudes/{$request->id}/tarea";
    $admin = ($this->as)(CondominiumRole::Admin);

    $admin->put($url, ['task_id' => $foreign->id])->assertNotFound();
    $admin->put($url, ['task_id' => $task->id])->assertRedirect();
    ($this->in)(function () use ($task): void {
        app(ArchiveTask::class)->handle($task);
    });
    $other = ($this->send)(($this->member)(CondominiumRole::Owner));
    $admin->put("/condominio/tareas/solicitudes/{$other->id}/tarea", ['task_id' => $task->id])->assertSessionHasErrors('task_id');

    ($this->in)(fn () => app(DeleteTask::class)->handle($task->fresh()));
    expect($request->fresh()->isPending())->toBeTrue()->and($request->fresh()->condominium_id)->toBe($this->a->id);
});
