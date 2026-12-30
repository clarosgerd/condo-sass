<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tasks\Actions\EnsureDefaultCatalogs;
use App\Modules\Tasks\Enums\RecurrenceFrequency;
use App\Modules\Tasks\Models\RecurringTask;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * RC1 (TAR-12): las tareas recurrentes, con su número R, su regla y la próxima fecha.
 */

beforeEach(function () {
    // Jueves 24 a las 21:00 en La Paz: en UTC ya es viernes 25.
    $this->travelTo(CarbonImmutable::parse('2026-12-24 21:00', 'America/La_Paz')->utc());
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
    $this->login = fn (User $user, ?Condominium $condominium = null) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => ($condominium ?? $this->a)->id]);
    $this->as = fn (CondominiumRole $role) => ($this->login)(($this->member)($role));
    $this->category = fn (string $name = 'Otros', ?Condominium $condominium = null) => ($this->in)(fn () => TaskCategory::query()->where('name', $name)->sole(), $condominium);
    $this->data = fn (array $overrides = []) => [
        'title' => ' Limpieza de tanques ', 'description' => '', 'priority' => 'medium',
        'category_id' => ($this->category)()->id, 'location_id' => '', 'assignee_id' => '', 'notes' => '', 'is_public' => false,
        'frequency' => 'monthly', 'workdays' => false, 'interval' => 6, 'weekdays' => [], 'month_day' => 10,
        'starts_on' => '2026-12-24', 'ends_on' => '', 'lead_days' => 5, ...$overrides,
    ];
    $this->list = function (?User $user = null): array {
        $props = [];
        ($user === null ? ($this->as)(CondominiumRole::Admin) : ($this->login)($user))->get('/condominio/tareas/recurrentes')->assertOk()
            ->assertInertia(function (Assert $page) use (&$props) {
                $page->component('condominium/tasks/recurring/index');
                $props = $page->toArray()['props'];
            });

        return $props;
    };
});

it('crea la recurrente con su número R y la lista muestra la regla y la próxima fecha', function () {
    $admin = ($this->member)(CondominiumRole::Admin);
    $worker = ($this->member)(CondominiumRole::Maintenance);

    ($this->login)($admin)->post('/condominio/tareas/recurrentes', ($this->data)(['assignee_id' => $worker->id]))
        ->assertRedirect('/condominio/tareas/recurrentes')->assertSessionHasNoErrors();
    ($this->login)($admin)->post('/condominio/tareas/recurrentes', ($this->data)([
        'title' => 'Barrer el hall', 'frequency' => 'daily', 'workdays' => true, 'interval' => 4, 'weekdays' => [6], 'month_day' => 3, 'lead_days' => 0,
    ]))->assertSessionHasNoErrors();
    ($this->login)($admin)->post('/condominio/tareas/recurrentes', ($this->data)([
        'title' => 'Revisar bombas', 'frequency' => 'weekly', 'interval' => 2, 'weekdays' => [4, 1], 'month_day' => '', 'lead_days' => 1,
    ]))->assertSessionHasNoErrors();

    $rows = collect(($this->list)($admin)['recurring'])->keyBy('number');

    expect($rows->keys()->all())->toBe(['R001', 'R002', 'R003'])
        ->and($rows['R001'])->toMatchArray([
            'title' => 'Limpieza de tanques', 'category' => 'Otros', 'assignee' => $worker->name,
            'rule' => 'Cada 6 meses: el día 10', 'lead_days' => 5, 'next' => '2027-06-10', 'is_active' => true,
        ])
        // Hoy en La Paz es jueves 24, aunque en UTC ya sea viernes.
        ->and($rows['R002'])->toMatchArray(['rule' => 'De lunes a viernes', 'next' => '2026-12-24'])
        ->and($rows['R003'])->toMatchArray(['rule' => 'Cada 2 semanas: lunes y jueves', 'next' => '2026-12-24']);

    // Se guarda solo lo que corresponde a cada frecuencia.
    $daily = ($this->in)(fn () => RecurringTask::query()->where('number', 2)->sole());
    expect($daily->frequency)->toBe(RecurrenceFrequency::Daily)
        ->and([$daily->interval, $daily->weekdays, $daily->month_day])->toBe([1, [1, 2, 3, 4, 5], null])
        ->and(($this->in)(fn () => RecurringTask::query()->where('number', 1)->sole()->weekdays))->toBeNull();

    // El otro condominio arranca su propia numeración.
    ($this->login)(($this->member)(CondominiumRole::Admin, $this->b), $this->b)
        ->post('/condominio/tareas/recurrentes', ($this->data)(['category_id' => ($this->category)('Otros', $this->b)->id]))->assertSessionHasNoErrors();
    expect(($this->in)(fn () => RecurringTask::query()->pluck('number')->all(), $this->b))->toBe([1]);
});

it('pide los días de la regla y los datos válidos', function () {
    $as = ($this->as)(CondominiumRole::Admin);

    $as->post('/condominio/tareas/recurrentes', ($this->data)(['frequency' => 'weekly', 'weekdays' => []]))->assertSessionHasErrors('weekdays');
    $as->post('/condominio/tareas/recurrentes', ($this->data)(['month_day' => '']))->assertSessionHasErrors('month_day');
    $as->post('/condominio/tareas/recurrentes', ($this->data)(['interval' => 13, 'lead_days' => 31, 'weekdays' => [8], 'ends_on' => '2026-12-01']))
        ->assertSessionHasErrors(['interval', 'lead_days', 'weekdays.0', 'ends_on']);

    // Una categoría inactiva no se ofrece; la de otro condominio, tampoco.
    ($this->in)(fn () => ($this->category)('Ruidos')->update(['is_active' => false]));
    $as->post('/condominio/tareas/recurrentes', ($this->data)(['category_id' => ($this->category)('Ruidos')->id]))->assertSessionHasErrors('category_id');
    $as->post('/condominio/tareas/recurrentes', ($this->data)(['category_id' => ($this->category)('Otros', $this->b)->id]))->assertSessionHasErrors('category_id');
    $as->post('/condominio/tareas/recurrentes', ($this->data)(['assignee_id' => ($this->member)(CondominiumRole::Board)->id]))->assertSessionHasErrors('assignee_id');

    expect(($this->in)(fn () => RecurringTask::query()->count()))->toBe(0);
});

it('edita la regla, la pausa y la reactiva', function () {
    $as = ($this->as)(CondominiumRole::Admin);
    $as->post('/condominio/tareas/recurrentes', ($this->data)());
    $recurring = ($this->in)(fn () => RecurringTask::query()->sole());

    $as->get("/condominio/tareas/recurrentes/{$recurring->id}/editar")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('condominium/tasks/recurring/form')
            ->where('recurring.number', 'R001')->where('recurring.month_day', 10)->where('today', '2026-12-24')->has('weekdays', 7));

    $as->put("/condominio/tareas/recurrentes/{$recurring->id}", ($this->data)(['frequency' => 'weekly', 'interval' => 1, 'weekdays' => [5], 'ends_on' => '2027-01-15']))
        ->assertRedirect('/condominio/tareas/recurrentes')->assertSessionHasNoErrors();
    expect(($this->list)()['recurring'][0])->toMatchArray(['rule' => 'Cada semana: viernes', 'next' => '2026-12-25', 'ends_on' => '2027-01-15']);

    $as->post("/condominio/tareas/recurrentes/{$recurring->id}/pausar")->assertRedirect('/condominio/tareas/recurrentes');
    expect(($this->list)()['recurring'][0])->toMatchArray(['is_active' => false, 'next' => null]);

    $as->post("/condominio/tareas/recurrentes/{$recurring->id}/reactivar")
        ->assertInertiaFlash('toast.message', 'Tarea recurrente R001 reactivada. Próxima: 25/12/2026.');

    // Terminada: reactivarla avisa que no tiene más fechas.
    $this->travelTo(CarbonImmutable::parse('2027-01-20 10:00', 'America/La_Paz')->utc());
    $as->post("/condominio/tareas/recurrentes/{$recurring->id}/reactivar")
        ->assertInertiaFlash('toast.message', 'Tarea recurrente R001 reactivada, pero ya no tiene fechas: revisá hasta cuándo va.');
    expect(($this->list)()['recurring'][0])->toMatchArray(['is_active' => true, 'next' => null]);
});

it('la ve el directorio sin manejarla; mantenimiento y los residentes no', function () {
    ($this->as)(CondominiumRole::Admin)->post('/condominio/tareas/recurrentes', ($this->data)());
    $recurring = ($this->in)(fn () => RecurringTask::query()->sole());
    $board = ($this->member)(CondominiumRole::Board);

    expect(($this->list)($board))->toMatchArray(['can' => ['view_all' => true, 'create' => false, 'manage' => false]]);
    ($this->login)($board)->get('/condominio/tareas/recurrentes/crear')->assertForbidden();
    ($this->login)($board)->post("/condominio/tareas/recurrentes/{$recurring->id}/pausar")->assertForbidden();

    foreach ([CondominiumRole::Maintenance, CondominiumRole::Owner] as $role) {
        ($this->as)($role)->get('/condominio/tareas/recurrentes')->assertForbidden();
    }

    // La de otro condominio no existe para este.
    ($this->login)(($this->member)(CondominiumRole::Admin, $this->b), $this->b)
        ->get("/condominio/tareas/recurrentes/{$recurring->id}/editar")->assertNotFound();
});
