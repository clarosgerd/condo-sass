<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\RestrictedPerson;
use App\Modules\Access\Models\Visit;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\DeleteUnit;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * L1 (ACC-04): personas restringidas. La administración las carga; portería ve la alerta y el
 * ingreso se registra igual, marcado.
 */

beforeEach(function () {
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create();
    app(EnsureDefaultAccessPoint::class)->handle($this->condominium->id);
    $this->in = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    $this->general = ($this->in)(fn () => AccessPoint::query()->sole());
    $this->unit = ($this->in)(fn () => Unit::factory()->create(['code' => 'A-101']));
    $this->other = ($this->in)(fn () => Unit::factory()->create(['code' => 'B-202']));

    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };

    $this->person = fn (array $overrides = []) => ($this->in)(fn () => RestrictedPerson::query()->create([
        'document' => '4455667', 'name' => 'Ricardo Saucedo', 'reason' => 'Daños en áreas comunes', 'unit_id' => null, 'is_active' => true,
        ...$overrides,
    ]));

    $this->entry = fn (array $overrides = []) => [
        'client_uuid' => (string) Str::uuid7(), 'type' => 'person', 'document' => '4455667',
        'access_point_id' => $this->general->id, ...$overrides,
    ];
});

it('la administración restringe un CI, normalizado, y lo ve en la lista', function () {
    ($this->as)(CondominiumRole::Admin)->post('/condominio/porteria/restringidos', [
        'document' => ' 4455 667 ', 'name' => '  Ricardo   Saucedo ', 'reason' => 'Daños en áreas comunes', 'unit_id' => $this->unit->id,
    ])->assertSessionHasNoErrors()->assertRedirect('/condominio/porteria/restringidos')
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'CI 4455667 restringido.']);

    $person = ($this->in)(fn () => RestrictedPerson::query()->sole());
    expect($person->document)->toBe('4455667')
        ->and($person->name)->toBe('Ricardo Saucedo')
        ->and($person->unit_id)->toBe($this->unit->id)
        ->and($person->is_active)->toBeTrue();

    ($this->as)(CondominiumRole::Admin)->get('/condominio/porteria/restringidos')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('condominium/access/restricted/index')
        ->has('people', 1)
        ->where('people.0.unit', 'A-101')
        ->where('people.0.attempts', 0)
        ->has('units', 2));
});

it('no repite un CI activo con el mismo alcance, pero sí con otro o si el anterior se levantó', function () {
    ($this->person)();
    $admin = ($this->as)(CondominiumRole::Admin);
    $data = ['document' => '4455667', 'reason' => 'Otra vez'];

    $admin->post('/condominio/porteria/restringidos', $data)->assertSessionHasErrors(['document' => 'Ese CI ya está restringido con el mismo alcance.']);
    $admin->post('/condominio/porteria/restringidos', [...$data, 'unit_id' => $this->unit->id])->assertSessionHasNoErrors();

    $global = ($this->in)(fn () => RestrictedPerson::query()->whereNull('unit_id')->sole());
    $admin->put("/condominio/porteria/restringidos/{$global->id}", ['document' => '4455667', 'reason' => 'Levantada', 'is_active' => false])->assertSessionHasNoErrors();
    $admin->post('/condominio/porteria/restringidos', $data)->assertSessionHasNoErrors();

    expect(($this->in)(fn () => RestrictedPerson::query()->count()))->toBe(3);
});

it('el índice único frena dos activas iguales aunque la validación no las vea', function () {
    ($this->person)();

    expect(fn () => ($this->person)())->toThrow(UniqueConstraintViolationException::class);
});

it('levanta la restricción de una vivienda que se desactivó', function () {
    $person = ($this->person)(['unit_id' => $this->unit->id]);
    ($this->in)(fn () => $this->unit->update(['is_active' => false]));
    $admin = ($this->as)(CondominiumRole::Admin);
    $data = ['document' => '4455667', 'reason' => 'Levantada', 'unit_id' => $this->unit->id, 'is_active' => false];

    $admin->put("/condominio/porteria/restringidos/{$person->id}", $data)->assertSessionHasNoErrors();
    expect($person->fresh()?->is_active)->toBeFalse()->and($person->fresh()?->unit_id)->toBe($this->unit->id);

    // Una nueva sí pide una vivienda activa.
    $admin->post('/condominio/porteria/restringidos', $data)->assertSessionHasErrors('unit_id');
});

it('una vivienda con personas restringidas no se borra', function () {
    ($this->person)(['unit_id' => $this->unit->id, 'is_active' => false]);

    expect(fn () => ($this->in)(fn () => app(DeleteUnit::class)->handle($this->unit)))
        ->toThrow(ValidationException::class, 'Tiene personas restringidas en portería');
});

it('valida motivo, CI y alcance', function () {
    $foreign = $this->tenant->run(Condominium::factory()->create()->id, fn () => Unit::factory()->create());

    ($this->as)(CondominiumRole::Admin)->post('/condominio/porteria/restringidos', ['document' => 'ab/12', 'reason' => ' ', 'unit_id' => $foreign->id])
        ->assertSessionHasErrors(['document' => 'El CI lleva solo números, letras y guion.', 'reason', 'unit_id']);
});

it('una visita con ese CI queda marcada y portería ve el aviso', function () {
    $person = ($this->person)();

    ($this->as)(CondominiumRole::Guard)->post('/condominio/porteria/ingresos', ($this->entry)(['document' => '44 55 667']))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'warning', 'message' => 'Ingreso de 4455667 registrado con alerta: persona restringida.']);

    $visit = ($this->in)(fn () => Visit::query()->sole());
    expect($visit->restricted_person_id)->toBe($person->id);

    ($this->as)(CondominiumRole::Guard)->get('/condominio/porteria')->assertInertia(fn (Assert $page) => $page
        ->where('restricted', [['document' => '4455667', 'name' => 'Ricardo Saucedo', 'reason' => 'Daños en áreas comunes', 'unit_id' => null]])
        ->where('inside.0.restricted', true));

    ($this->as)(CondominiumRole::Admin)->get('/condominio/porteria/restringidos')->assertInertia(fn (Assert $page) => $page
        ->where('people.0.attempts', 1)
        ->where('people.0.last_attempt_at', fn (?string $at) => $at !== null));
});

it('la restricción de una vivienda solo alerta si la visita va ahí', function () {
    $person = ($this->person)(['unit_id' => $this->unit->id]);
    $guard = ($this->as)(CondominiumRole::Guard);

    $guard->post('/condominio/porteria/ingresos', ($this->entry)(['unit_id' => $this->other->id]));
    $guard->post('/condominio/porteria/ingresos', ($this->entry)());
    $guard->post('/condominio/porteria/ingresos', ($this->entry)(['unit_id' => $this->unit->id]));

    expect(($this->in)(fn () => Visit::query()->orderBy('id')->pluck('restricted_person_id')->all()))->toBe([null, null, $person->id]);
});

it('una restricción levantada no marca ni se manda a portería', function () {
    ($this->person)(['is_active' => false]);

    ($this->as)(CondominiumRole::Guard)->post('/condominio/porteria/ingresos', ($this->entry)())
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Ingreso de 4455667 registrado.']);

    expect(($this->in)(fn () => Visit::query()->sole()->restricted_person_id))->toBeNull();
    ($this->as)(CondominiumRole::Guard)->get('/condominio/porteria')->assertInertia(fn (Assert $page) => $page->where('restricted', []));
});

it('no se ve ni se cambia una restricción de otro condominio', function () {
    $foreign = $this->tenant->run(Condominium::factory()->create()->id, fn () => RestrictedPerson::query()->create([
        'document' => '1', 'reason' => 'x', 'is_active' => true,
    ]));

    ($this->as)(CondominiumRole::Admin)->put("/condominio/porteria/restringidos/{$foreign->id}", ['document' => '1', 'reason' => 'y'])->assertNotFound();
    ($this->as)(CondominiumRole::Admin)->get('/condominio/porteria/restringidos')->assertInertia(fn (Assert $page) => $page->has('people', 0));
});

it('solo access.manage administra la lista', function (CondominiumRole $role, int $status) {
    $person = ($this->person)();
    $as = ($this->as)($role);

    $as->get('/condominio/porteria/restringidos')->assertStatus($status);
    $as->post('/condominio/porteria/restringidos', ['document' => '999', 'reason' => 'x'])->assertStatus($status === 200 ? 302 : 403);
    $as->put("/condominio/porteria/restringidos/{$person->id}", ['document' => '4455667', 'reason' => 'x'])->assertStatus($status === 200 ? 302 : 403);
})->with([
    'administración' => [CondominiumRole::Admin, 200],
    'guardia' => [CondominiumRole::Guard, 403],
    'directorio' => [CondominiumRole::Board, 403],
    'propietario' => [CondominiumRole::Owner, 403],
]);
