<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tasks\Actions\EnsureDefaultCatalogs;
use App\Modules\Tasks\Actions\SaveTask;
use App\Modules\Tasks\Actions\SendRequest;
use App\Modules\Tasks\Enums\TaskPriority;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/*
 * T4 (API v1): solicitudes de los residentes, tareas públicas y tareas para quien trabaja en ellas.
 */

beforeEach(function () {
    Storage::fake('local');
    Notification::fake();
    [$this->a, $this->b] = Condominium::factory()->count(2)->create();
    foreach ([$this->a, $this->b] as $condominium) {
        app(EnsureDefaultCatalogs::class)->handle($condominium->id);
    }
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => app(TenantContext::class)->run(($condominium ?? $this->a)->id, $callback);
    $this->member = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->a, $user, $role);

        return $user;
    };
    $this->api = function (User $user, string $method, string $uri, array $data = []): TestResponse {
        app('auth')->forgetGuards();

        return $this->withToken($user->createToken('Teléfono')->plainTextToken)
            ->json($method, '/api/v1/'.$uri, $data, ['X-Condominium-Id' => (string) $this->a->id]);
    };
    $this->task = fn (array $overrides = [], ?Condominium $condominium = null): Task => ($this->in)(fn () => app(SaveTask::class)->handle(null, [
        'title' => 'Ascensor', 'description' => null, 'priority' => TaskPriority::Medium,
        'category_id' => TaskCategory::query()->where('name', 'Ascensores')->sole()->id,
        'location_id' => null, 'assignee_id' => null, 'due_date' => null, 'notes' => null, ...$overrides,
    ]), $condominium);
});

it('un residente envía una solicitud con foto y la sigue', function () {
    $owner = ($this->member)(CondominiumRole::Owner);
    $setup = ($this->api)($owner, 'GET', 'task-requests/setup')->assertOk()->json('data');
    $pets = collect($setup['categories'])->firstWhere('name', 'Mascotas');
    expect($pets['coexistence'])->toBeTrue()->and($setup['locations'])->not->toBeEmpty();

    $id = ($this->api)($owner, 'POST', 'task-requests', ['title' => 'Perros sueltos', 'category_id' => $pets['id']])->assertCreated()
        ->assertJsonPath('data.status', ['value' => 'sent', 'label' => 'Enviada'])->assertJsonPath('data.can_attach', true)->json('data.id');
    $file = ($this->api)($owner, 'POST', "task-requests/{$id}/attachments", ['file' => UploadedFile::fake()->image('perro.jpg')])->assertOk()
        ->assertJsonPath('data.attachments.0.file_name', 'perro.jpg')->assertJsonMissingPath('data.attachments.0.file_path')->json('data.attachments.0.id');

    ($this->api)($owner, 'GET', 'task-requests')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.next_cursor', null);
    $signed = ($this->api)($owner, 'GET', "task-attachments/{$file}/download")->assertOk()->json('data.url');

    // Otro residente no la ve, ni su archivo.
    $other = ($this->member)(CondominiumRole::Tenant);
    ($this->api)($other, 'GET', 'task-requests')->assertJsonCount(0, 'data');
    ($this->api)($other, 'GET', "task-requests/{$id}")->assertForbidden();
    ($this->api)($other, 'GET', "task-attachments/{$file}/download")->assertForbidden();
    ($this->api)($other, 'DELETE', "task-attachments/{$file}")->assertForbidden();

    app('auth')->forgetGuards();
    $this->flushHeaders();
    $this->get($signed)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get($signed.'x')->assertForbidden();
    $this->travel(11)->minutes();
    $this->get($signed)->assertForbidden();

    ($this->api)($owner, 'DELETE', "task-attachments/{$file}")->assertNoContent();
});

it('los errores de validación usan el formato de la API', function () {
    ($this->api)(($this->member)(CondominiumRole::Owner), 'POST', 'task-requests', ['title' => ''])->assertUnprocessable()
        ->assertJsonStructure(['error' => ['code', 'message', 'fields' => ['title', 'category_id']]]);
});

it('los residentes ven de las tareas públicas solo en qué están', function () {
    ($this->task)(['title' => 'Pública', 'is_public' => true, 'notes' => 'Llamar a Pedro']);
    ($this->task)(['title' => 'Privada']);
    ($this->task)(['title' => 'Ajena', 'is_public' => true], $this->b);
    $owner = ($this->member)(CondominiumRole::Owner);

    $data = ($this->api)($owner, 'GET', 'tasks/public')->assertOk()->assertJsonCount(1, 'data')->json('data.0');
    expect(array_keys($data))->toBe(['id', 'title', 'category_id', 'category', 'location', 'status', 'created_at'])->and($data['title'])->toBe('Pública');
    ($this->api)($owner, 'GET', 'tasks')->assertForbidden();
    ($this->api)($owner, 'GET', "tasks/{$data['id']}")->assertForbidden();
});

it('mantenimiento trabaja desde la app en las suyas, hasta dejarlas en revisión', function () {
    $worker = ($this->member)(CondominiumRole::Maintenance);
    $owner = ($this->member)(CondominiumRole::Owner);
    $task = ($this->task)(['assignee_id' => $worker->id]);
    $other = ($this->task)(['title' => 'De otra persona']);
    $foreign = ($this->task)([], $this->b);
    $request = ($this->in)(fn () => app(SendRequest::class)->handle(['title' => 'Se trabó', 'description' => null, 'category_id' => $task->category_id, 'location_id' => null], $owner->id));
    $request->forceFill(['task_id' => $task->id])->save();

    ($this->api)($worker, 'GET', 'tasks')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $task->id)
        ->assertJsonPath('data.0.requests.0.title', 'Se trabó')->assertDontSee($owner->name, false);
    ($this->api)($worker, 'GET', "tasks/{$other->id}")->assertForbidden();
    ($this->api)($worker, 'GET', "tasks/{$foreign->id}")->assertNotFound();

    ($this->api)($worker, 'GET', "tasks/{$task->id}")->assertJsonPath('data.statuses.*.value', ['in_progress', 'in_review']);
    ($this->api)($worker, 'POST', "tasks/{$task->id}/attachments", ['file' => UploadedFile::fake()->image('antes.png')])->assertOk()->assertJsonCount(1, 'data.attachments');
    ($this->api)($worker, 'POST', "tasks/{$task->id}/comments", ['body' => 'Cambié el motor'])->assertOk()->assertJsonPath('data.comments.0.user', $worker->name);
    ($this->api)($worker, 'PUT', "tasks/{$task->id}/status", ['status' => 'done'])->assertUnprocessable();
    ($this->api)($worker, 'PUT', "tasks/{$task->id}/status", ['status' => 'in_review'])->assertOk()->assertJsonPath('data.status.value', 'in_review');

    $admin = ($this->member)(CondominiumRole::Admin);
    ($this->api)($admin, 'PUT', "tasks/{$task->id}/status", ['status' => 'done'])->assertOk();
    ($this->api)($admin, 'GET', 'tasks')->assertJsonCount(1, 'data');
    ($this->api)($admin, 'GET', 'tasks?status=all')->assertJsonCount(2, 'data');
    ($this->api)($owner, 'GET', "task-requests/{$request->id}")->assertJsonPath('data.status.value', 'resolved')->assertJsonPath('data.can_attach', false);
});
