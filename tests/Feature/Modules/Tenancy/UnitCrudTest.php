<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\EnsureAdministrationUnit;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Enums\UnitType;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * C3: viviendas del condominio activo.
 */

beforeEach(function () {
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['unit_label' => 'departamento']);
    $this->admin = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $this->admin, CondominiumRole::Admin);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);
});

function unitPayload(array $overrides = []): array
{
    return ['code' => 'a-101', 'block' => 'A', 'floor' => '1', 'type' => 'dwelling', 'aliquot' => '1.25', 'area_m2' => '85.5', 'is_active' => '1', ...$overrides];
}

it('crea una vivienda con el código normalizado', function () {
    $this->actingAs($this->admin)->post('/condominio/viviendas', unitPayload(['code' => '  a-101 ']))
        ->assertRedirect();

    $unit = ($this->inCondo)(fn () => Unit::query()->sole());

    expect($unit->code)->toBe('A-101')
        ->and($unit->condominium_id)->toBe($this->condominium->id)
        ->and($unit->type)->toBe(UnitType::Dwelling)
        ->and($unit->aliquot)->toBe('1.25000');
});

it('el código es único en el condominio pero se repite entre condominios', function () {
    ($this->inCondo)(fn () => Unit::factory()->create(['code' => 'A-101']));

    $this->actingAs($this->admin)->post('/condominio/viviendas', unitPayload())
        ->assertSessionHasErrors(['code' => 'Ya hay una unidad con ese código en este condominio.']);

    $other = Condominium::factory()->create();
    $otherAdmin = User::factory()->create();
    app(AddMember::class)->handle($other, $otherAdmin, CondominiumRole::Admin);

    $this->actingAs($otherAdmin)->post('/condominio/viviendas', unitPayload())->assertRedirect()->assertSessionHasNoErrors();
});

it('valida tipo, alícuota y superficie, y no deja crear otra Administración', function () {
    $this->actingAs($this->admin)
        ->post('/condominio/viviendas', unitPayload(['type' => 'administration', 'aliquot' => '120', 'area_m2' => '-1']))
        ->assertSessionHasErrors(['type', 'aliquot', 'area_m2']);
});

it('lista con búsqueda y filtro, con la Administración primero', function () {
    app(EnsureAdministrationUnit::class)->handle($this->condominium);
    ($this->inCondo)(function () {
        Unit::factory()->create(['code' => 'B-201', 'block' => 'B']);
        Unit::factory()->create(['code' => 'A-101', 'block' => 'A']);
        Unit::factory()->create(['code' => 'L-1', 'type' => UnitType::Commercial]);
    });

    $this->actingAs($this->admin)->get('/condominio/viviendas')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/units/index')
            ->where('units.data.0.code', 'ADM')
            ->where('units.data.1.code', 'A-101')
            ->where('units.total', 4)
            ->where('can.create', true));

    $this->actingAs($this->admin)->get('/condominio/viviendas?q=b-2')
        ->assertInertia(fn (Assert $page) => $page->where('units.total', 1)->where('units.data.0.code', 'B-201'));

    $this->actingAs($this->admin)->get('/condominio/viviendas?type=commercial')
        ->assertInertia(fn (Assert $page) => $page->where('units.total', 1)->where('units.data.0.code', 'L-1'));

    // Los comodines de LIKE se buscan como texto.
    $this->actingAs($this->admin)->get('/condominio/viviendas?q=%25')
        ->assertInertia(fn (Assert $page) => $page->where('units.total', 0));
});

it('edita una vivienda y la desactiva', function () {
    $unit = ($this->inCondo)(fn () => Unit::factory()->create(['code' => 'A-101']));

    $this->actingAs($this->admin)->put("/condominio/viviendas/{$unit->id}", unitPayload(['code' => 'A-102', 'is_active' => null]))
        ->assertRedirect("/condominio/viviendas/{$unit->id}");

    $unit = ($this->inCondo)(fn () => $unit->fresh());

    expect($unit->code)->toBe('A-102')->and($unit->is_active)->toBeFalse();
});

it('la unidad Administración se crea con el condominio, no cambia de tipo, no se desactiva ni se borra', function () {
    $superadmin = User::factory()->superadmin()->create();
    $organization = Organization::factory()->create();

    $this->actingAs($superadmin)->post("/plataforma/organizaciones/{$organization->id}/condominios", [
        'name' => 'Nuevo', 'country' => 'BO', 'currency' => 'BOB', 'timezone' => 'America/La_Paz',
        'unit_label' => 'vivienda', 'admin_email' => $this->admin->email,
    ])->assertRedirect();

    $condominium = Condominium::query()->where('name', 'Nuevo')->sole();
    $adm = $this->tenant->run($condominium->id, fn () => Unit::query()->sole());

    expect($adm->code)->toBe('ADM')->and($adm->isAdministration())->toBeTrue();

    $this->actingAs($this->admin)->post("/condominio/cambiar/{$condominium->id}")->assertRedirect('/dashboard');

    $this->actingAs($this->admin)
        ->put("/condominio/viviendas/{$adm->id}", unitPayload(['code' => 'ADMIN', 'type' => 'dwelling', 'is_active' => null]))
        ->assertRedirect();

    $adm = $this->tenant->run($condominium->id, fn () => $adm->fresh());

    expect($adm->code)->toBe('ADMIN')
        ->and($adm->type)->toBe(UnitType::Administration)
        ->and($adm->is_active)->toBeTrue();

    $this->actingAs($this->admin)->delete("/condominio/viviendas/{$adm->id}")->assertForbidden();
});

it('la base no admite dos unidades Administración en un condominio', function () {
    app(EnsureAdministrationUnit::class)->handle($this->condominium);
    app(EnsureAdministrationUnit::class)->handle($this->condominium);

    expect(($this->inCondo)(fn () => Unit::query()->count()))->toBe(1);

    ($this->inCondo)(fn () => Unit::factory()->create(['code' => 'X', 'type' => UnitType::Administration]));
})->throws(QueryException::class);

it('borra una vivienda sin residentes y no una con residentes', function () {
    [$empty, $occupied] = ($this->inCondo)(fn () => [Unit::factory()->create(), Unit::factory()->create()]);
    ($this->inCondo)(fn () => UnitResident::query()->create(['unit_id' => $occupied->id, 'user_id' => User::factory()->create()->id]));

    $this->actingAs($this->admin)->delete("/condominio/viviendas/{$empty->id}")->assertRedirect('/condominio/viviendas');
    $this->actingAs($this->admin)->from("/condominio/viviendas/{$occupied->id}")
        ->delete("/condominio/viviendas/{$occupied->id}")
        ->assertSessionHasErrors('unit');

    expect(($this->inCondo)(fn () => Unit::query()->pluck('id')->all()))->toBe([$occupied->id]);
});

it('directorio y contador ven las viviendas pero no las gestionan; los residentes no las ven', function (CondominiumRole $role, bool $sees) {
    $unit = ($this->inCondo)(fn () => Unit::factory()->create());
    $user = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $user, $role);

    $this->actingAs($user)->get('/condominio/viviendas')->assertStatus($sees ? 200 : 403);
    $this->actingAs($user)->get("/condominio/viviendas/{$unit->id}")->assertStatus($sees ? 200 : 403);
    $this->actingAs($user)->get('/condominio/viviendas/crear')->assertForbidden();
    $this->actingAs($user)->post('/condominio/viviendas', unitPayload())->assertForbidden();
    $this->actingAs($user)->put("/condominio/viviendas/{$unit->id}", unitPayload())->assertForbidden();
    $this->actingAs($user)->delete("/condominio/viviendas/{$unit->id}")->assertForbidden();
})->with([
    'directorio' => [CondominiumRole::Board, true],
    'contador' => [CondominiumRole::Accountant, true],
    'guardia' => [CondominiumRole::Guard, false],
    'propietario' => [CondominiumRole::Owner, false],
]);

it('la interfaz recibe la etiqueta de la unidad del condominio', function () {
    $this->actingAs($this->admin)->get('/condominio/viviendas')
        ->assertInertia(fn (Assert $page) => $page
            ->where('tenant.unitLabel', 'departamento')
            ->where('tenant.unitLabelPlural', 'departamentos'));

    expect(Condominium::factory()->make(['unit_label' => 'local'])->unitLabelPlural())->toBe('locales');
});
