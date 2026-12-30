<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tasks\Actions\EnsureDefaultCatalogs;
use App\Modules\Tasks\Models\RecurringTask;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tasks\Notifications\TaskNotice;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * TV1 (TAR-13): una tarea privada se comparte con personal de mantenimiento (la ve entera, comenta y
 * sube fotos) y con viviendas (sus residentes la ven como una pública).
 */

beforeEach(function () {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-24 10:00', 'America/La_Paz')->utc());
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
    $this->admin = ($this->member)(CondominiumRole::Admin);
    $this->worker = ($this->member)(CondominiumRole::Maintenance);
    $this->helper = ($this->member)(CondominiumRole::Maintenance);
    $this->other = ($this->member)(CondominiumRole::Maintenance);
    [$this->a3, $this->a4, $this->a5] = ($this->in)(fn () => [
        Unit::factory()->create(['code' => 'A-3']), Unit::factory()->create(['code' => 'A-4']), Unit::factory()->create(['code' => 'A-5']),
    ]);
    $this->resident = function (Unit $unit, string $email) {
        $user = ($this->in)(fn () => app(AddResident::class)->handle($unit, ['name' => $email, 'email' => $email, 'relation' => 'owner', 'is_primary' => true]))->user;
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    };
    $this->leak = fn (array $overrides = []) => [
        'title' => 'Filtración en el baño', 'description' => '', 'priority' => 'high',
        'category_id' => ($this->in)(fn () => TaskCategory::query()->where('name', 'Agua y cañerías')->sole()->id),
        'location_id' => '', 'assignee_id' => $this->worker->id, 'due_date' => '', 'notes' => '', 'is_public' => false,
        'staff_ids' => [$this->helper->id], 'unit_ids' => [$this->a3->id, $this->a4->id], ...$overrides,
    ];
    $this->api = function (User $user, string $uri): TestResponse {
        app('auth')->forgetGuards();

        return $this->withToken($user->createToken('Teléfono')->plainTextToken)->getJson('/api/v1/'.$uri, ['X-Condominium-Id' => (string) $this->a->id]);
    };
    $this->task = fn () => ($this->in)(fn () => Task::query()->latest('id')->firstOrFail());
    $this->seen = function (User $user): array {
        $titles = [];
        ($this->login)($user)->get('/condominio/solicitudes')->assertOk()
            ->assertInertia(function (Assert $page) use (&$titles) {
                $titles = array_column($page->toArray()['props']['tasks'], 'title');
            });

        return $titles;
    };
});

it('el personal sumado la ve entera, comenta y sube fotos, pero no cambia el estado', function () {
    ($this->login)($this->admin)->post('/condominio/tareas', ($this->leak)())->assertSessionHasNoErrors();
    $task = ($this->task)();

    // En su tablero y en la app, como el responsable; al resto de mantenimiento no le aparece.
    foreach ([[$this->helper, 1], [$this->other, 0]] as [$user, $count]) {
        ($this->login)($user)->get('/condominio/tareas')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('tasks.data', $count));
        ($this->api)($user, 'tasks')->assertOk()->assertJsonCount($count, 'data');
    }

    ($this->login)($this->helper)->get("/condominio/tareas/{$task->id}")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('statuses', [])->where('can.attach', true)->where('can.comment', true)->where('task.shared_with', null));
    ($this->login)($this->helper)->post("/condominio/tareas/{$task->id}/comentarios", ['body' => 'Llevo la llave de paso'])->assertRedirect();
    ($this->login)($this->helper)->put("/condominio/tareas/{$task->id}/estado", ['status' => 'in_progress'])->assertForbidden();
    ($this->login)($this->other)->get("/condominio/tareas/{$task->id}")->assertForbidden();

    // El comentario le llega a la administración y al responsable; a quien lo escribió, no.
    expect(Notification::sent($this->worker, TaskNotice::class)->last()->title)->toContain('comentario')
        ->and(Notification::sent($this->admin, TaskNotice::class)->last()->title)->toContain('comentario')
        ->and(Notification::sent($this->helper, TaskNotice::class))->toHaveCount(0);

    // Hecha pública, la lista ya no cuenta: la ven los residentes, no el personal sumado.
    ($this->login)($this->admin)->put("/condominio/tareas/{$task->id}", ($this->leak)(['is_public' => true]))->assertSessionHasNoErrors();
    ($this->login)($this->helper)->get("/condominio/tareas/{$task->id}")->assertForbidden();
});

it('las viviendas elegidas la ven como una pública; las demás, no', function () {
    $in3 = ($this->resident)($this->a3, 'tres@demo.test');
    $in5 = ($this->resident)($this->a5, 'cinco@demo.test');
    ($this->login)($this->admin)->post('/condominio/tareas', ($this->leak)())->assertSessionHasNoErrors();
    $task = ($this->task)();

    expect(($this->seen)($in3))->toBe(['Filtración en el baño'])
        ->and(($this->seen)($in5))->toBe([]);

    ($this->api)($in3, 'tasks/public')->assertOk()
        ->assertJsonPath('data.0.title', 'Filtración en el baño')
        // Lo mismo que una pública: sin responsable ni con quién más se compartió.
        ->assertJsonMissingPath('data.0.assignee')->assertJsonMissingPath('data.0.units');
    // No la abre como tarea: no es del personal.
    ($this->login)($in3)->get("/condominio/tareas/{$task->id}")->assertForbidden();

    // La administración ve con quién se compartió.
    ($this->login)($this->admin)->get("/condominio/tareas/{$task->id}")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('task.shared_with', ['staff' => [$this->helper->name], 'units' => ['A-3', 'A-4']]));

    // Sacar la vivienda la saca de su lista.
    ($this->login)($this->admin)->put("/condominio/tareas/{$task->id}", ($this->leak)(['unit_ids' => [$this->a4->id]]))->assertSessionHasNoErrors();
    expect(($this->seen)($in3))->toBe([]);
});

it('solo deja elegir personal de mantenimiento y viviendas del condominio', function () {
    $as = ($this->login)($this->admin);
    $board = ($this->member)(CondominiumRole::Board);
    $elsewhere = ($this->in)(fn () => Unit::factory()->create(['code' => 'B-1']), $this->b);

    $as->post('/condominio/tareas', ($this->leak)(['staff_ids' => [$board->id]]))->assertSessionHasErrors('staff_ids');
    $as->post('/condominio/tareas', ($this->leak)(['unit_ids' => [$elsewhere->id]]))->assertSessionHasErrors('unit_ids');
    // Nada a medias: no quedó ninguna tarea.
    expect(($this->in)(fn () => Task::query()->count()))->toBe(0);

    // Lo que ya tenía se acepta aunque esa persona haya dejado el puesto.
    $as->post('/condominio/tareas', ($this->leak)())->assertSessionHasNoErrors();
    Membership::query()->where('user_id', $this->helper->id)->update(['status' => Membership::STATUS_INACTIVE]);
    $as->put('/condominio/tareas/'.($this->task)()->id, ($this->leak)(['title' => 'Filtración en el baño del 3']))->assertSessionHasNoErrors();

    $as->get('/condominio/tareas/'.($this->task)()->id.'/editar')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('viewers.staff_ids', [$this->helper->id])
            ->where('viewers.unit_ids', [$this->a3->id, $this->a4->id])->has('viewers.units', 3));
});

it('la recurrente copia quién más la ve a cada tarea que crea', function () {
    ($this->login)($this->admin)->post('/condominio/tareas/recurrentes', [
        'title' => 'Revisar la cañería del bloque A', 'description' => '', 'priority' => 'medium',
        'category_id' => ($this->in)(fn () => TaskCategory::query()->where('name', 'Agua y cañerías')->sole()->id),
        'location_id' => '', 'assignee_id' => $this->worker->id, 'notes' => '', 'is_public' => false,
        'frequency' => 'daily', 'workdays' => false, 'interval' => 1, 'weekdays' => [], 'month_day' => '',
        'starts_on' => '2026-12-24', 'ends_on' => '', 'lead_days' => 0,
        'staff_ids' => [$this->helper->id, $this->other->id], 'unit_ids' => [$this->a3->id],
    ])->assertSessionHasNoErrors();
    // Uno deja el puesto antes de que se cree la tarea.
    Membership::query()->where('user_id', $this->other->id)->update(['status' => Membership::STATUS_INACTIVE]);

    $this->artisan('tareas:generar-recurrentes')->assertSuccessful();
    $task = ($this->task)();

    ($this->login)($this->admin)->get("/condominio/tareas/{$task->id}")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('task.shared_with', ['staff' => [$this->helper->name], 'units' => ['A-3']]));
    expect(($this->seen)(($this->resident)($this->a3, 'tres@demo.test')))->toBe(['Revisar la cañería del bloque A']);

    ($this->login)($this->admin)->get('/condominio/tareas/recurrentes/'.($this->in)(fn () => RecurringTask::query()->sole()->id).'/editar')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('viewers.staff_ids', [$this->helper->id, $this->other->id])->where('viewers.unit_ids', [$this->a3->id]));
});
