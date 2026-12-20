<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tasks\Actions\AddAttachment;
use App\Modules\Tasks\Actions\AddComment;
use App\Modules\Tasks\Actions\ArchiveTask;
use App\Modules\Tasks\Actions\ChangeTaskStatus;
use App\Modules\Tasks\Actions\EnsureDefaultCatalogs;
use App\Modules\Tasks\Actions\SaveTask;
use App\Modules\Tasks\Enums\TaskPriority;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskAttachment;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tasks\Models\TaskComment;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * S1 y S2 (TAR-04, TAR-05): adjuntos, comentarios e historial de una tarea.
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
});

it('quien tiene la tarea sube una foto, y la ven los que ven la tarea', function () {
    $worker = ($this->member)(CondominiumRole::Maintenance);
    $task = ($this->task)(['assignee_id' => $worker->id]);
    $url = "/condominio/tareas/{$task->id}";

    ($this->login)($worker)->post("{$url}/adjuntos", ['file' => UploadedFile::fake()->image('ascensor.jpg')])->assertRedirect($url);

    $attachment = ($this->in)(fn () => TaskAttachment::query()->sole());
    expect($attachment->file_path)->toStartWith("tasks/{$this->a->id}/")->and($attachment->user_id)->toBe($worker->id);
    Storage::disk('local')->assertExists($attachment->file_path);

    ($this->as)(CondominiumRole::Board)->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('attachments.0.file_name', 'ascensor.jpg')->where('attachments.0.is_image', true)
        ->where('attachments.0.user', $worker->name)->where('attachments.0.can_delete', false)
        ->where('can.attach', false)->where('can.comment', true));
    $this->get("{$url}/adjuntos/{$attachment->id}")->assertOk()->assertHeader('Content-Type', 'image/jpeg');

    // El directorio mira: no sube. Otra persona de mantenimiento ni la ve.
    $this->post("{$url}/adjuntos", ['file' => UploadedFile::fake()->image('otra.jpg')])->assertForbidden();
    ($this->as)(CondominiumRole::Maintenance)->get("{$url}/adjuntos/{$attachment->id}")->assertForbidden();
    ($this->as)(CondominiumRole::Owner)->get("{$url}/adjuntos/{$attachment->id}")->assertForbidden();
});

it('rechaza lo que no es un archivo permitido', function (UploadedFile $file) {
    $task = ($this->task)();

    ($this->as)(CondominiumRole::Admin)->post("/condominio/tareas/{$task->id}/adjuntos", ['file' => $file])->assertSessionHasErrors('file');
    expect(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'ejecutable' => [fn () => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')],
    'página' => [fn () => UploadedFile::fake()->createWithContent('nota.html', '<script>alert(1)</script>')],
    'más de 10 MB' => [fn () => UploadedFile::fake()->create('plano.pdf', 10_241, 'application/pdf')],
]);

it('acepta seis archivos, y el séptimo no deja nada guardado', function () {
    $task = ($this->task)();
    $add = fn () => ($this->in)(fn () => app(AddAttachment::class)->handle($task, UploadedFile::fake()->image('f.png'), 'f.png', null));

    foreach (range(1, AddAttachment::MAX) as $ignored) {
        $add();
    }

    expect($add)->toThrow(ValidationException::class)
        ->and(Storage::disk('local')->allFiles())->toHaveCount(AddAttachment::MAX);
});

it('un adjunto lo borra quien lo subió o la administración', function () {
    $worker = ($this->member)(CondominiumRole::Maintenance);
    $task = ($this->task)(['assignee_id' => $worker->id]);
    $add = fn (?User $user) => ($this->in)(fn () => app(AddAttachment::class)->handle($task, UploadedFile::fake()->image('f.png'), 'f.png', $user?->id));
    [$own, $other, $last] = [$add($worker), $add(null), $add($worker)];
    $url = fn (TaskAttachment $attachment) => "/condominio/tareas/{$task->id}/adjuntos/{$attachment->id}";

    $as = ($this->login)($worker);
    $as->delete($url($other))->assertForbidden();
    $as->delete($url($own))->assertRedirect();
    Storage::disk('local')->assertMissing($own->file_path);

    // Finalizada, mantenimiento ya no la cambia.
    ($this->in)(fn () => app(ChangeTaskStatus::class)->handle($task, TaskStatus::Done));
    $as->delete($url($last))->assertForbidden();
    ($this->as)(CondominiumRole::Admin)->delete($url($last))->assertRedirect();
});

it('no se llega a un adjunto o un comentario por otra tarea ni desde otro condominio', function () {
    [$task, $second, $foreign] = [($this->task)(), ($this->task)(), ($this->task)(condominium: $this->b)];
    $attach = fn (Task $task, ?Condominium $condominium = null) => ($this->in)(fn () => app(AddAttachment::class)->handle($task, UploadedFile::fake()->image('f.png'), 'f.png', null), $condominium);
    $attachment = $attach($task);
    $foreignFile = $attach($foreign, $this->b);
    $comment = ($this->in)(fn () => app(AddComment::class)->handle($task, 'Hola', null));
    $admin = ($this->as)(CondominiumRole::Admin);

    $admin->get("/condominio/tareas/{$second->id}/adjuntos/{$attachment->id}")->assertNotFound();
    $admin->delete("/condominio/tareas/{$second->id}/adjuntos/{$attachment->id}")->assertNotFound();
    $admin->delete("/condominio/tareas/{$second->id}/comentarios/{$comment->id}")->assertNotFound();
    $admin->get("/condominio/tareas/{$foreign->id}/adjuntos/{$foreignFile->id}")->assertNotFound();
    $admin->get("/condominio/tareas/{$task->id}/adjuntos/{$foreignFile->id}")->assertNotFound();
});

it('comenta quien ve la tarea, y cada uno borra lo suyo', function () {
    $worker = ($this->member)(CondominiumRole::Maintenance);
    $board = ($this->member)(CondominiumRole::Board);
    $task = ($this->task)(['assignee_id' => $worker->id]);
    $url = "/condominio/tareas/{$task->id}";

    ($this->login)($worker)->post("{$url}/comentarios", ['body' => "  Falta un repuesto\nllega el lunes "])->assertRedirect($url);
    ($this->login)($worker)->post("{$url}/comentarios", ['body' => '   '])->assertSessionHasErrors('body');
    ($this->login)($board)->post("{$url}/comentarios", ['body' => 'Gracias'])->assertRedirect($url);
    ($this->as)(CondominiumRole::Maintenance)->post("{$url}/comentarios", ['body' => 'Ajeno'])->assertForbidden();

    [$first, $second] = ($this->in)(fn () => TaskComment::query()->orderBy('id')->get())->all();
    ($this->login)($board)->get($url)->assertInertia(fn (Assert $page) => $page->has('comments', 2)
        ->where('comments.0.body', "Falta un repuesto\nllega el lunes")->where('comments.0.user', $worker->name)->where('comments.0.can_delete', false)
        ->where('comments.1.can_delete', true));
    $this->delete("{$url}/comentarios/{$first->id}")->assertForbidden();
    $this->delete("{$url}/comentarios/{$second->id}")->assertRedirect($url);
    ($this->as)(CondominiumRole::Admin)->delete("{$url}/comentarios/{$first->id}")->assertRedirect($url);
});

it('el historial dice quién cambió qué, en palabras', function () {
    $worker = ($this->member)(CondominiumRole::Maintenance);
    $task = ($this->task)();
    $url = "/condominio/tareas/{$task->id}";
    $admin = ($this->member)(CondominiumRole::Admin);

    ($this->login)($admin)->put($url, [
        'title' => $task->title, 'priority' => 'high', 'category_id' => $task->category_id,
        'assignee_id' => $worker->id, 'due_date' => '2026-12-20',
    ])->assertRedirect($url);
    ($this->login)($worker)->put("{$url}/estado", ['status' => 'in_progress']);

    ($this->login)($worker)->get($url)->assertInertia(fn (Assert $page) => $page->has('history', 3)
        ->where('history.0.who', $worker->name)->where('history.0.changes', ['Pasó la tarea a «En proceso».'])
        ->where('history.1.who', $admin->name)->where('history.1.changes', fn ($changes) => $changes->sort()->values()->all() === [
            'Fecha límite: 20/12/2026.', 'Prioridad: Alta.', "Responsable: {$worker->name}.",
        ])
        ->where('history.2.changes', ['Creó la tarea.']));
});

it('archivada no recibe nada, y al borrarla se van sus archivos', function () {
    $task = ($this->task)();
    ($this->in)(function () use ($task): void {
        app(AddAttachment::class)->handle($task, UploadedFile::fake()->image('f.png'), 'f.png', null);
        app(AddComment::class)->handle($task, 'Hola', null);
        app(ArchiveTask::class)->handle($task);
    });
    $admin = ($this->as)(CondominiumRole::Admin);
    $url = "/condominio/tareas/{$task->id}";

    $admin->post("{$url}/adjuntos", ['file' => UploadedFile::fake()->image('g.png')])->assertForbidden();
    $admin->post("{$url}/comentarios", ['body' => 'Tarde'])->assertForbidden();

    $admin->delete($url)->assertRedirect();
    expect(Storage::disk('local')->allFiles())->toBe([])
        ->and(($this->in)(fn () => TaskComment::query()->exists()))->toBeFalse();
});
