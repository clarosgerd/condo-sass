<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tasks\Models\ResidentRequest;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Notifications\TaskNotice;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Tenancy\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Cierre de 14-tareas-backlog: un residente envía una solicitud con foto, la administración la
 * convierte en tarea, mantenimiento la resuelve y el residente ve en qué quedó. Es el recorrido de
 * docs/demo-tareas.md, sobre los datos de ejemplo.
 */

it('de la solicitud a la respuesta', function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);
    Notification::fake();
    $condominium = Condominium::query()->where('name', 'Torres del Sur')->sole();
    $in = fn (Closure $callback) => app(TenantContext::class)->run($condominium->id, $callback);
    $user = fn (string $who): User => User::query()->where('email', "{$who}@demo.test")->sole();
    $as = fn (string $who) => $this->actingAs($user($who))->withSession([ResolveCondominium::SESSION_KEY => $condominium->id]);
    $titles = fn (string $who): array => Notification::sent($user($who), TaskNotice::class)->map(fn (TaskNotice $notice) => $notice->title)->all();
    $category = $in(fn () => Task::query()->where('title', 'Cambiar focos del pasillo')->sole()->category_id);

    // La residente la envía con una foto.
    $as('propietario')->post('/condominio/solicitudes', ['title' => 'No prende la luz', 'category_id' => $category])->assertRedirect();
    $request = $in(fn () => ResidentRequest::query()->latest('id')->firstOrFail());
    $this->post("/condominio/solicitudes/{$request->id}/adjuntos", ['file' => UploadedFile::fake()->image('luz.jpg')])->assertRedirect();

    // La administración la convierte en tarea y la asigna.
    $as('admin')->post('/condominio/tareas', [
        'title' => 'Luz del pasillo', 'priority' => 'medium', 'category_id' => $category,
        'assignee_id' => $user('mantenimiento')->id, 'is_public' => true, 'request_id' => $request->id,
    ])->assertRedirect();
    $task = $in(fn () => $request->fresh()->task);

    // Mantenimiento ve la foto, la arregla y avisa.
    $as('mantenimiento')->get("/condominio/tareas/{$task->id}")->assertInertia(fn (Assert $page) => $page->has('requests.0.attachments', 1)->where('requests.0.user', null));
    $this->put("/condominio/tareas/{$task->id}/estado", ['status' => 'in_review'])->assertRedirect();
    $this->post("/condominio/tareas/{$task->id}/comentarios", ['body' => 'Cambié el foco.'])->assertRedirect();

    // La administración la finaliza, y la residente ve en qué quedó.
    $as('admin')->put("/condominio/tareas/{$task->id}/estado", ['status' => 'done'])->assertRedirect();
    $as('propietario')->get("/condominio/solicitudes/{$request->id}")->assertInertia(fn (Assert $page) => $page->where('request.status_label', 'Resuelta'));

    expect($titles('propietario'))->toBe(['aceptaron tu solicitud', 'se resolvió tu solicitud'])
        ->and($titles('mantenimiento'))->toBe(['te asignaron una tarea'])
        ->and($titles('admin'))->toBe(['solicitud nueva', 'una tarea espera tu revisión', 'comentario en la tarea '.$task->label()]);
});
