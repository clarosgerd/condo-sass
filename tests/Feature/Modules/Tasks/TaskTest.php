<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tasks\Actions\ChangeTaskStatus;
use App\Modules\Tasks\Actions\EnsureDefaultCatalogs;
use App\Modules\Tasks\Actions\SaveTask;
use App\Modules\Tasks\Enums\TaskPriority;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Listings\TaskList;
use App\Modules\Tasks\Models\Location;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tasks\Support\DefaultCatalogs;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Events\CondominiumCreated;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Export\ExportRegistry;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * R1 y R2 (TAR-02, TAR-03): categorías, ubicaciones y tareas con número correlativo.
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
    $this->data = fn (array $overrides = []) => [
        'title' => ' El ascensor no funciona ', 'description' => '', 'priority' => 'high',
        'category_id' => ($this->category)()->id, 'location_id' => '', 'assignee_id' => '', 'due_date' => '2026-12-20', 'notes' => '', ...$overrides,
    ];
});

it('un condominio nuevo nace con sus categorías y ubicaciones, una sola vez', function () {
    $new = Condominium::factory()->create();
    event(new CondominiumCreated($new->id));
    event(new CondominiumCreated($new->id));

    expect(($this->in)(fn () => TaskCategory::query()->count(), $new))->toBe(count(DefaultCatalogs::categories()))
        ->and(($this->in)(fn () => Location::query()->count(), $new))->toBe(count(DefaultCatalogs::locations()));
});

it('la administración crea una tarea con su número', function () {
    $worker = ($this->member)(CondominiumRole::Maintenance);
    $admin = ($this->as)(CondominiumRole::Admin);

    $admin->get('/condominio/tareas/crear')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('condominium/tasks/form')->where('task', null)->has('categories', 7)->has('assignees', 2));
    $admin->post('/condominio/tareas', ($this->data)(['assignee_id' => $worker->id]))->assertSessionHasNoErrors();

    $task = ($this->in)(fn () => Task::query()->sole());
    expect($task->number)->toBe(1)->and($task->label())->toBe('001')
        ->and($task->title)->toBe('El ascensor no funciona')->and($task->description)->toBeNull()
        ->and($task->status)->toBe(TaskStatus::New)->and($task->priority)->toBe(TaskPriority::High)
        ->and($task->assignee_id)->toBe($worker->id)->and($task->created_by)->not->toBeNull()
        ->and($task->due_date?->toDateString())->toBe('2026-12-20');
    $admin->get("/condominio/tareas/{$task->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('task.number', '001')->where('task.assignee', $worker->name)->where('can.update', true)->has('statuses', 4));
});

it('el número es correlativo en cada condominio y no cambia al editar', function () {
    ($this->task)();
    $second = ($this->task)();
    $other = ($this->task)(condominium: $this->b);

    expect($second->number)->toBe(2)->and($other->number)->toBe(1);

    ($this->as)(CondominiumRole::Admin)->put("/condominio/tareas/{$second->id}", ($this->data)(['title' => 'Otro título']))->assertSessionHasNoErrors();
    $second->refresh();
    expect($second->title)->toBe('Otro título')->and($second->number)->toBe(2);
});

it('valida la tarea', function (array $overrides, string $field) {
    ($this->as)(CondominiumRole::Admin)->post('/condominio/tareas', ($this->data)($overrides))->assertSessionHasErrors($field);

    expect(($this->in)(fn () => Task::query()->exists()))->toBeFalse()
        ->and(DB::table('sequences')->where('key', 'tasks')->exists())->toBeFalse();
})->with([
    'sin título' => [['title' => ' '], 'title'],
    'título largo' => [['title' => str_repeat('a', 151)], 'title'],
    'sin categoría' => [['category_id' => ''], 'category_id'],
    'prioridad rara' => [['priority' => 'urgent'], 'priority'],
    'fecha mal' => [['due_date' => '20/12/2026'], 'due_date'],
]);

it('no acepta una categoría, una ubicación o un responsable que no corresponden', function () {
    $admin = ($this->as)(CondominiumRole::Admin);
    $store = fn (array $overrides) => $admin->post('/condominio/tareas', ($this->data)($overrides));

    $store(['category_id' => ($this->category)('Ascensores', $this->b)->id])->assertSessionHasErrors('category_id');
    $store(['location_id' => ($this->in)(fn () => Location::query()->firstOrFail()->id, $this->b)])->assertSessionHasErrors('location_id');
    $store(['assignee_id' => ($this->member)(CondominiumRole::Owner)->id])->assertSessionHasErrors('assignee_id');
    $store(['assignee_id' => ($this->member)(CondominiumRole::Maintenance, $this->b)->id])->assertSessionHasErrors('assignee_id');

    // Una desactivada no se ofrece a una tarea nueva, pero la que ya la tiene se puede editar.
    $task = ($this->task)();
    ($this->in)(fn () => ($this->category)()->update(['is_active' => false]));
    $store([])->assertSessionHasErrors('category_id');
    $admin->put("/condominio/tareas/{$task->id}", ($this->data)())->assertSessionHasNoErrors();
    $admin->get("/condominio/tareas/{$task->id}/editar")->assertInertia(fn (Assert $page) => $page->has('categories', 7));
});

it('mantenimiento ve solo sus tareas y avisa en qué están, pero no las finaliza', function () {
    $worker = ($this->member)(CondominiumRole::Maintenance);
    $mine = ($this->task)(['assignee_id' => $worker->id]);
    $other = ($this->task)();
    $as = ($this->login)($worker);

    $as->get('/condominio/tareas?status=all')->assertInertia(fn (Assert $page) => $page
        ->has('tasks.data', 1)->where('tasks.data.0.id', $mine->id)->where('can.view_all', false)->where('can.create', false)->where('assignees', []));
    $as->get("/condominio/tareas?status=all&assignee={$other->id}")->assertInertia(fn (Assert $page) => $page->has('tasks.data', 0));
    $as->get("/condominio/tareas/{$other->id}")->assertForbidden();
    $as->put("/condominio/tareas/{$other->id}/estado", ['status' => 'in_progress'])->assertForbidden();
    $as->get("/condominio/tareas/{$mine->id}")->assertInertia(fn (Assert $page) => $page->where('can.update', false)->has('statuses', 2));

    $as->put("/condominio/tareas/{$mine->id}/estado", ['status' => 'in_review'])->assertSessionHasNoErrors();
    expect($mine->fresh()->status)->toBe(TaskStatus::InReview);
    $as->put("/condominio/tareas/{$mine->id}/estado", ['status' => 'done'])->assertSessionHasErrors('status');
    $as->get("/condominio/tareas/{$mine->id}/editar")->assertForbidden();
    $as->put("/condominio/tareas/{$mine->id}", ($this->data)())->assertForbidden();

    // Finalizada, ya no la cambia.
    ($this->in)(fn () => app(ChangeTaskStatus::class)->handle($mine->fresh(), TaskStatus::Done));
    $as->put("/condominio/tareas/{$mine->id}/estado", ['status' => 'in_progress'])->assertForbidden();
});

it('finalizar guarda cuándo, y reabrir lo borra', function () {
    $task = ($this->task)();
    $admin = ($this->as)(CondominiumRole::Admin);

    $admin->put("/condominio/tareas/{$task->id}/estado", ['status' => 'done'])->assertRedirect("/condominio/tareas/{$task->id}");
    expect($task->fresh()->completed_at)->not->toBeNull();

    $admin->put("/condominio/tareas/{$task->id}/estado", ['status' => 'in_progress'])->assertSessionHasNoErrors();
    expect($task->fresh()->completed_at)->toBeNull();

    expect(fn () => DB::table('tasks')->where('id', $task->id)->update(['status' => 'done']))->toThrow(QueryException::class, 'tasks_status_check');
});

it('lista las abiertas, filtra, busca por número y marca las vencidas', function () {
    $worker = ($this->member)(CondominiumRole::Maintenance);
    ($this->task)(['title' => 'Sin fecha']);
    ($this->task)(['title' => 'Vence hoy', 'due_date' => CarbonImmutable::parse('2026-12-16'), 'assignee_id' => $worker->id]);
    ($this->task)(['title' => 'Vencida', 'due_date' => CarbonImmutable::parse('2026-12-15'), 'priority' => TaskPriority::High]);
    ($this->task)(['title' => 'Cerrada', 'due_date' => CarbonImmutable::parse('2026-12-01')], TaskStatus::Done);
    $board = ($this->as)(CondominiumRole::Board);
    $titles = function (string $query) use ($board): array {
        $found = [];
        $board->get('/condominio/tareas'.$query)->assertOk()->assertInertia(function (Assert $page) use (&$found) {
            $found = array_column($page->toArray()['props']['tasks']['data'], 'title');
        });

        return $found;
    };

    expect($titles(''))->toBe(['Vencida', 'Vence hoy', 'Sin fecha'])
        ->and($titles('?status=overdue'))->toBe(['Vencida'])
        ->and($titles('?status=done'))->toBe(['Cerrada'])
        ->and($titles('?status=all'))->toHaveCount(4)
        ->and($titles('?status=cualquiera'))->toHaveCount(3)
        ->and($titles('?priority=high'))->toBe(['Vencida'])
        ->and($titles('?assignee='.$worker->id))->toBe(['Vence hoy'])
        ->and($titles('?assignee=none'))->toBe(['Vencida', 'Sin fecha'])
        ->and($titles('?category='.($this->category)('Ruidos')->id))->toBe([])
        ->and($titles('?q=%23002'))->toBe(['Vence hoy'])
        ->and($titles('?q=fecha'))->toBe(['Sin fecha'])
        ->and($titles('?q=99999999999999999999'))->toBe([]);
    $board->get('/condominio/tareas')->assertInertia(fn (Assert $page) => $page->where('tasks.data.0.overdue', true)->where('tasks.data.1.overdue', false));
});

it('exporta con los mismos filtros, solo quien ve todas', function () {
    ($this->task)();
    ($this->task)([], TaskStatus::Done);
    $registry = app(ExportRegistry::class);

    $rows = ($this->in)(fn () => iterator_to_array((new TaskList(Request::create('/', 'GET', ['status' => 'done'])))->exportRows(), false));
    expect($rows)->toHaveCount(1)->and($rows[0][0])->toBe('002');

    foreach ([[CondominiumRole::Admin, true], [CondominiumRole::Board, true], [CondominiumRole::Maintenance, false], [CondominiumRole::Owner, false]] as [$role, $allowed]) {
        $user = ($this->member)($role);
        expect(($this->in)(fn () => $registry->allows('tasks.tasks', $user)))->toBe($allowed);
    }
});

it('el directorio mira y los demás no entran', function () {
    $task = ($this->task)();
    $board = ($this->as)(CondominiumRole::Board);
    $board->get("/condominio/tareas/{$task->id}")->assertOk()->assertInertia(fn (Assert $page) => $page->where('statuses', [])->where('can.update', false));
    $board->put("/condominio/tareas/{$task->id}/estado", ['status' => 'done'])->assertForbidden();
    $board->post('/condominio/tareas', ($this->data)())->assertForbidden();
    $board->get('/condominio/tareas/catalogos')->assertForbidden();

    foreach ([CondominiumRole::Owner, CondominiumRole::Guard, CondominiumRole::Accountant] as $role) {
        $user = ($this->as)($role);
        $user->get('/condominio/tareas')->assertForbidden();
        $user->get("/condominio/tareas/{$task->id}")->assertForbidden();
    }
});

it('no se toca nada de otro condominio', function () {
    $task = ($this->task)(condominium: $this->b);
    $category = ($this->category)('Ascensores', $this->b);
    $admin = ($this->as)(CondominiumRole::Admin);

    $admin->get("/condominio/tareas/{$task->id}")->assertNotFound();
    $admin->put("/condominio/tareas/{$task->id}", ($this->data)())->assertNotFound();
    $admin->put("/condominio/tareas/{$task->id}/estado", ['status' => 'done'])->assertNotFound();
    $admin->put("/condominio/tareas/categorias/{$category->id}", ['name' => 'X', 'kind' => 'repair'])->assertNotFound();
});

it('la administración agrega, edita y desactiva categorías y ubicaciones', function () {
    $admin = ($this->as)(CondominiumRole::Admin);
    $admin->get('/condominio/tareas/catalogos')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('condominium/tasks/catalogs')->has('categories', 7)->has('locations', 5)->has('kinds', 2));

    $admin->post('/condominio/tareas/categorias', ['name' => '  Plagas  y   roedores ', 'kind' => 'repair'])->assertSessionHasNoErrors();
    $category = ($this->category)('Plagas y roedores');
    $admin->put("/condominio/tareas/categorias/{$category->id}", ['name' => 'PLAGAS Y ROEDORES', 'kind' => 'coexistence', 'is_active' => false])->assertSessionHasNoErrors();
    expect($category->fresh()->is_active)->toBeFalse()->and($category->fresh()->kind->value)->toBe('coexistence');

    $admin->post('/condominio/tareas/categorias', ['name' => 'ascensores', 'kind' => 'repair'])->assertSessionHasErrors('name');
    $admin->post('/condominio/tareas/categorias', ['name' => 'Otra', 'kind' => 'x'])->assertSessionHasErrors('kind');
    // Una ubicación puede llamarse como una categoría.
    $admin->post('/condominio/tareas/ubicaciones', ['name' => 'Ascensores'])->assertSessionHasNoErrors();
    $admin->post('/condominio/tareas/ubicaciones', ['name' => 'parqueo'])->assertSessionHasErrors('name');
    $location = ($this->in)(fn () => Location::query()->where('name', 'Ascensores')->sole());
    $admin->put("/condominio/tareas/ubicaciones/{$location->id}", ['name' => 'Terraza'])->assertSessionHasNoErrors();
    expect($location->fresh()->name)->toBe('Terraza');

    ($this->as)(CondominiumRole::Maintenance)->post('/condominio/tareas/ubicaciones', ['name' => 'Nueva'])->assertForbidden();
});
