<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Community\Actions\EnsureDefaultMessageTemplates;
use App\Modules\Community\Models\MessageTemplate;
use App\Modules\Tasks\Actions\ChangeTaskStatus;
use App\Modules\Tasks\Actions\EnsureDefaultCatalogs;
use App\Modules\Tasks\Actions\SaveTask;
use App\Modules\Tasks\Enums\TaskPriority;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * TW2 (TAR-14): la administración comparte una tarea pública por WhatsApp con un mensaje de
 * «Arreglos»; el enlace lleva a «Lo que se está atendiendo» con la tarea resaltada.
 */

beforeEach(function () {
    [$this->a, $this->b] = Condominium::factory()->count(2)->create(['name' => 'Torres del Sol', 'timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => app(TenantContext::class)->run(($condominium ?? $this->a)->id, $callback);
    foreach ([$this->a, $this->b] as $condominium) {
        app(EnsureDefaultCatalogs::class)->handle($condominium->id);
        app(EnsureDefaultMessageTemplates::class)->handle($condominium->id);
    }
    $this->member = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->a, $user, $role);

        return $user;
    };
    $this->login = fn (User $user) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->a->id]);
    $this->admin = ($this->member)(CondominiumRole::Admin);
    $this->task = fn (array $overrides = [], array $state = []) => ($this->in)(fn () => tap(app(SaveTask::class)->handle(null, [
        'title' => 'Ascensor del bloque A', 'description' => null, 'priority' => TaskPriority::Medium,
        'category_id' => TaskCategory::query()->where('name', 'Ascensores')->sole()->id,
        'location_id' => null, 'assignee_id' => null, 'due_date' => null, 'notes' => null, 'is_public' => true, ...$overrides,
    ]), fn (Task $task) => $task->forceFill($state)->save()));
    $this->share = function (User $user, Task $task): ?array {
        $share = [];
        ($this->login)($user)->get('/condominio/tareas/'.$task->id)->assertOk()
            ->assertInertia(function (Assert $page) use (&$share) {
                $share = $page->toArray()['props']['share'];
            });

        return $share;
    };
});

it('propone el mensaje de «Arreglos» que va con el estado y completa la tarea', function () {
    $task = ($this->task)();
    $titles = fn (array $share): array => array_column($share['templates'], 'title', 'id');

    $share = ($this->share)($this->admin, $task);

    expect($titles($share))->toBe(($this->in)(fn () => MessageTemplate::query()->where('topic', 'Arreglos')->orderBy('id')->pluck('title', 'id')->all()))
        ->and($titles($share)[$share['suggested']])->toBe('Fuera de servicio')
        ->and($share['known'])->toMatchArray(['condominio' => 'Torres del Sol', 'equipo o lugar' => 'Ascensor del bloque A'])
        ->and($share['url'])->toBe(route('condominium.requests.index', ['tarea' => $task->id]));

    foreach ([TaskStatus::InProgress->value => 'Avance', TaskStatus::InReview->value => 'Avance', TaskStatus::Done->value => 'Solucionado'] as $status => $title) {
        ($this->in)(fn () => app(ChangeTaskStatus::class)->handle($task, TaskStatus::from($status)));
        $share = ($this->share)($this->admin, $task);

        expect($titles($share)[$share['suggested']])->toBe($title);
    }

    // Con los de «Arreglos» renombrados se propone el primero; sin ninguno, solo el texto simple.
    ($this->in)(fn () => MessageTemplate::query()->where('topic', 'Arreglos')->update(['title' => DB::raw("title || ' (nuevo)'")]));
    $share = ($this->share)($this->admin, $task);
    expect($share['suggested'])->toBe($share['templates'][0]['id']);

    ($this->in)(fn () => MessageTemplate::query()->where('topic', 'Arreglos')->delete());
    expect(($this->share)($this->admin, $task))->toMatchArray(['templates' => [], 'suggested' => null]);
});

it('solo se comparte una tarea pública sin archivar, y solo la administración', function () {
    $public = ($this->task)();
    $worker = ($this->member)(CondominiumRole::Maintenance);

    expect(($this->share)(($this->member)(CondominiumRole::Board), $public))->toBeNull()
        ->and(($this->share)($worker, ($this->task)(['assignee_id' => $worker->id])))->toBeNull()
        ->and(($this->share)($this->admin, ($this->task)(['is_public' => false])))->toBeNull()
        ->and(($this->share)($this->admin, ($this->task)(state: ['archived_at' => now()])))->toBeNull()
        ->and(($this->share)($this->admin, $public))->not->toBeNull();
});

it('el enlace lleva al residente a la lista con la tarea resaltada', function () {
    $task = ($this->task)();
    $hidden = ($this->task)(['is_public' => false]);
    $resident = ($this->in)(fn () => app(AddResident::class)->handle(Unit::factory()->create(), [
        'name' => 'Vecina', 'email' => 'vecina@example.test', 'relation' => 'owner', 'is_primary' => true,
    ]))->user;
    $resident->forceFill(['email_verified_at' => now()])->save();

    // Sin sesión, vuelve al mismo enlace después de entrar.
    $this->get('/condominio/solicitudes?tarea='.$task->id)->assertRedirect(route('login'));
    expect(session('url.intended'))->toBe(url('/condominio/solicitudes?tarea='.$task->id));

    ($this->login)($resident)->get('/condominio/solicitudes?tarea='.$task->id)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('highlight', $task->id)
            ->where('tasks', fn ($tasks) => collect($tasks)->pluck('id')->contains($task->id)));

    // Una privada no aparece aunque venga en el enlace: la página avisa que ya no está.
    ($this->login)($resident)->get('/condominio/solicitudes?tarea='.$hidden->id)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('highlight', $hidden->id)
            ->where('tasks', fn ($tasks) => ! collect($tasks)->pluck('id')->contains($hidden->id)));

    ($this->login)($resident)->get('/condominio/solicitudes')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('highlight', null));
});
