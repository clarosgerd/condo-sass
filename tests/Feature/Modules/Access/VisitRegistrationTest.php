<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\Visit;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Actions\DeleteUnit;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * K2 (ACC-02): registro de ingresos desde portería.
 */

beforeEach(function () {
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['unit_label' => 'departamento']);
    app(EnsureDefaultAccessPoint::class)->handle($this->condominium->id);
    $this->in = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    $this->general = ($this->in)(fn () => AccessPoint::query()->sole());
    $this->unit = ($this->in)(function () {
        $unit = Unit::factory()->create(['code' => 'A-101']);
        app(AddResident::class)->handle($unit, ['name' => 'Rosa Rojas', 'email' => 'rosa@demo.test', 'relation' => 'owner', 'is_primary' => true]);

        return $unit;
    });

    $this->guard = User::factory()->create(['name' => 'Gabriel Guardia']);
    app(AddMember::class)->handle($this->condominium, $this->guard, CondominiumRole::Guard);
    $this->asGuard = fn () => $this->actingAs($this->guard)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);

    $this->entry = fn (array $overrides = []) => [
        'client_uuid' => (string) Str::uuid7(),
        'type' => 'person',
        'document' => '5123456',
        'access_point_id' => $this->general->id,
        ...$overrides,
    ];
});

it('el guardia ve la pantalla de portería con viviendas, puntos y un uuid nuevo', function () {
    ($this->asGuard)()->get('/condominio/porteria')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('condominium/access/gate')
        ->where('units', [['value' => $this->unit->id, 'label' => 'A-101 · Rosa Rojas']])
        ->where('points', [['value' => $this->general->id, 'label' => 'General']])
        ->has('types', 3)
        ->where('inside', [])
        ->where('inside_total', 0)
        ->where('exited_today', [])
        ->where('client_uuid', fn (string $uuid) => Str::isUuid($uuid)));
});

it('registra un ingreso con la hora del servidor y lo muestra en los de hoy', function () {
    $this->travelTo(now()->setTimezone('America/La_Paz')->setTime(15, 31));

    ($this->asGuard)()->post('/condominio/porteria/ingresos', ($this->entry)([
        'document' => ' 512 3456 lp ', 'name' => '  Carlos   Méndez ', 'unit_id' => $this->unit->id,
        'plate' => '2333 ckt', 'notes' => 'Trae herramientas',
    ]))->assertRedirect('/condominio/porteria')->assertSessionHasNoErrors();

    $visit = ($this->in)(fn () => Visit::query()->sole());

    expect($visit->document)->toBe('5123456LP')
        ->and($visit->name)->toBe('Carlos Méndez')
        ->and($visit->plate)->toBe('2333CKT')
        ->and($visit->unit_id)->toBe($this->unit->id)
        ->and($visit->access_point_id)->toBe($this->general->id)
        ->and($visit->entered_at->equalTo(now()))->toBeTrue()
        ->and($visit->exited_at)->toBeNull()
        ->and($visit->source)->toBe('guard')
        ->and($visit->registered_by)->toBe($this->guard->id);

    ($this->asGuard)()->get('/condominio/porteria')->assertInertia(fn (Assert $page) => $page
        ->has('inside', 1)
        ->where('inside_total', 1)
        ->where('inside.0.name', 'Carlos Méndez')
        ->where('inside.0.unit', 'A-101')
        ->where('inside.0.type_label', 'Persona')
        ->where('inside.0.entered_today', true)
        ->where('inside.0.exited_at', null));

    $event = DB::table('activity_log')->where('subject_type', $visit->getMorphClass())->where('subject_id', $visit->id)->value('event');
    expect($event)->toBe('created');
});

it('alcanza con el CI o con el nombre', function () {
    ($this->asGuard)()->post('/condominio/porteria/ingresos', ($this->entry)(['document' => '']))
        ->assertSessionHasErrors(['document' => 'Anotá el CI o el nombre.']);

    ($this->asGuard)()->post('/condominio/porteria/ingresos', ($this->entry)(['document' => '', 'type' => 'delivery', 'name' => 'Pedidos Ya']))
        ->assertSessionHasNoErrors();
    ($this->asGuard)()->post('/condominio/porteria/ingresos', ($this->entry)())->assertSessionHasNoErrors();

    expect(($this->in)(fn () => Visit::query()->count()))->toBe(2);

    // La base también lo exige.
    expect(fn () => DB::transaction(fn () => DB::table('visits')->insert([
        'condominium_id' => $this->condominium->id, 'client_uuid' => (string) Str::uuid7(), 'type' => 'person',
        'access_point_id' => $this->general->id, 'entered_at' => now(),
    ])))->toThrow(QueryException::class);
});

it('el mismo uuid no duplica el ingreso', function () {
    $entry = ($this->entry)();

    ($this->asGuard)()->post('/condominio/porteria/ingresos', $entry)->assertSessionHasNoErrors();
    ($this->asGuard)()->post('/condominio/porteria/ingresos', $entry)
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'info', 'message' => 'Ese ingreso ya estaba registrado.']);

    expect(($this->in)(fn () => Visit::query()->count()))->toBe(1);
});

it('rechaza viviendas y puntos inactivos o de otro condominio', function () {
    $other = Condominium::factory()->create();
    app(EnsureDefaultAccessPoint::class)->handle($other->id);
    $foreignPoint = $this->tenant->run($other->id, fn () => AccessPoint::query()->sole());
    $foreignUnit = $this->tenant->run($other->id, fn () => Unit::factory()->create());
    $inactiveUnit = ($this->in)(fn () => Unit::factory()->create(['is_active' => false]));
    $closed = ($this->in)(function () {
        AccessPoint::query()->create(['name' => 'Peatonal']);

        return AccessPoint::query()->create(['name' => 'Vehicular', 'is_active' => false]);
    });

    foreach ([$foreignUnit->id, $inactiveUnit->id] as $unitId) {
        ($this->asGuard)()->post('/condominio/porteria/ingresos', ($this->entry)(['unit_id' => $unitId]))
            ->assertSessionHasErrors(['unit_id' => 'Elegí una vivienda activa del condominio.']);
    }

    foreach ([$foreignPoint->id, $closed->id] as $pointId) {
        ($this->asGuard)()->post('/condominio/porteria/ingresos', ($this->entry)(['access_point_id' => $pointId]))
            ->assertSessionHasErrors(['access_point_id' => 'Elegí un punto de acceso activo.']);
    }

    expect(Visit::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('solo quien tiene access.register entra a portería', function (CondominiumRole $role, int $status) {
    $user = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $user, $role);
    $as = $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);

    $as->get('/condominio/porteria')->assertStatus($status);
    $as->post('/condominio/porteria/ingresos', ($this->entry)())->assertStatus($status === 200 ? 302 : 403);
})->with([
    'administración' => [CondominiumRole::Admin, 200],
    'directorio' => [CondominiumRole::Board, 403],
    'contador' => [CondominiumRole::Accountant, 403],
    'propietario' => [CondominiumRole::Owner, 403],
]);

it('adentro van todas las abiertas del condominio; salieron hoy, según la hora de salida en La Paz', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 23:30', 'America/La_Paz'));
    ($this->asGuard)()->post('/condominio/porteria/ingresos', ($this->entry)(['document' => 'AYER']));

    $this->travelTo(CarbonImmutable::parse('2026-12-18 08:00', 'America/La_Paz'));
    ($this->asGuard)()->post('/condominio/porteria/ingresos', ($this->entry)(['document' => 'HOY']));

    $other = Condominium::factory()->create();
    app(EnsureDefaultAccessPoint::class)->handle($other->id);
    $this->tenant->run($other->id, fn () => Visit::query()->create([
        'client_uuid' => (string) Str::uuid7(), 'document' => 'OTRO', 'entered_at' => now(),
        'access_point_id' => AccessPoint::query()->sole()->id,
    ]));

    $this->travelTo(CarbonImmutable::parse('2026-12-18 09:00', 'America/La_Paz'));
    ($this->asGuard)()->get('/condominio/porteria')->assertInertia(fn (Assert $page) => $page
        ->where('inside_total', 2)
        ->where('inside.0.document', 'HOY')->where('inside.0.entered_today', true)
        ->where('inside.1.document', 'AYER')->where('inside.1.entered_today', false)
        ->where('exited_today', []));

    // AYER sale hoy: sale de adentro y aparece en "salieron hoy".
    $ayer = ($this->in)(fn () => Visit::query()->where('document', 'AYER')->sole());
    ($this->asGuard)()->post('/condominio/porteria/salidas', ['visit_ids' => [$ayer->id]])->assertSessionHasNoErrors();

    ($this->asGuard)()->get('/condominio/porteria')->assertInertia(fn (Assert $page) => $page
        ->where('inside_total', 1)
        ->has('exited_today', 1)->where('exited_today.0.document', 'AYER'));
});

it('una vivienda con visitas no se borra', function () {
    $empty = ($this->in)(fn () => Unit::factory()->create(['code' => 'B-101']));
    ($this->asGuard)()->post('/condominio/porteria/ingresos', ($this->entry)(['unit_id' => $empty->id]));

    expect(fn () => ($this->in)(fn () => app(DeleteUnit::class)->handle($empty)))
        ->toThrow(ValidationException::class, 'Tiene visitas en la bitácora de portería');
});
