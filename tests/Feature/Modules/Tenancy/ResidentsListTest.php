<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * C8: listado de todos los residentes del condominio activo.
 */

beforeEach(function () {
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create();
    $this->admin = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $this->admin, CondominiumRole::Admin);

    $this->tenant->run($this->condominium->id, function () {
        $a = Unit::factory()->create(['code' => 'A-101']);
        $b = Unit::factory()->create(['code' => 'B-202']);
        app(AddResident::class)->handle($a, ['name' => 'Zoe Rojas', 'email' => 'zoe@ejemplo.bo', 'relation' => 'owner', 'is_primary' => true]);
        app(AddResident::class)->handle($b, ['name' => 'Ana Pérez', 'email' => 'ana@ejemplo.bo', 'relation' => 'tenant']);
        app(AddResident::class)->handle($b, ['name' => 'Beto Pérez', 'email' => 'beto@ejemplo.bo', 'relation' => 'family']);
    });
});

it('lista los residentes con su vivienda, por nombre', function () {
    $this->actingAs($this->admin)->get('/condominio/residentes')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/residents/index')
            ->where('residents.total', 3)
            ->where('residents.data.0.name', 'Ana Pérez')
            ->where('residents.data.0.unit.code', 'B-202')
            ->where('residents.data.2.name', 'Zoe Rojas')
            ->where('residents.data.2.is_primary', true)
            ->has('relations', 3));
});

it('busca por nombre, correo o vivienda, filtra por relación y ordena por vivienda', function () {
    $this->actingAs($this->admin)->get('/condominio/residentes?q=pérez')
        ->assertInertia(fn (Assert $page) => $page->where('residents.total', 2));

    $this->actingAs($this->admin)->get('/condominio/residentes?q=ZOE@')
        ->assertInertia(fn (Assert $page) => $page->where('residents.total', 1)->where('residents.data.0.name', 'Zoe Rojas'));

    $this->actingAs($this->admin)->get('/condominio/residentes?q=b-202')
        ->assertInertia(fn (Assert $page) => $page->where('residents.total', 2));

    $this->actingAs($this->admin)->get('/condominio/residentes?relation=family')
        ->assertInertia(fn (Assert $page) => $page
            ->where('residents.total', 1)
            ->where('residents.data.0.name', 'Beto Pérez')
            ->where('filters.relation', 'family'));

    $this->actingAs($this->admin)->get('/condominio/residentes?sort=unit&direction=asc')
        ->assertInertia(fn (Assert $page) => $page->where('residents.data.0.unit.code', 'A-101'));
});

it('no muestra residentes de otro condominio', function () {
    $other = Condominium::factory()->create();
    $otherAdmin = User::factory()->create();
    app(AddMember::class)->handle($other, $otherAdmin, CondominiumRole::Admin);
    $this->tenant->run($other->id, function () {
        $unit = Unit::factory()->create(['code' => 'A-101']);
        app(AddResident::class)->handle($unit, ['name' => 'Ajeno', 'email' => 'ajeno@ejemplo.bo', 'relation' => 'owner']);
    });

    $this->actingAs($this->admin)->get('/condominio/residentes?q=ajeno')
        ->assertInertia(fn (Assert $page) => $page->where('residents.total', 0));

    $this->actingAs($otherAdmin)->get('/condominio/residentes')
        ->assertInertia(fn (Assert $page) => $page->where('residents.total', 1)->where('residents.data.0.name', 'Ajeno'));
});

it('lo ven administración, directorio y contador; no la guardia ni un residente', function () {
    foreach ([CondominiumRole::Board, CondominiumRole::Accountant] as $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);
        $this->actingAs($user)->get('/condominio/residentes')->assertOk();
    }

    $guard = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $guard, CondominiumRole::Guard);
    $this->actingAs($guard)->get('/condominio/residentes')->assertForbidden();

    $resident = User::query()->where('email', 'zoe@ejemplo.bo')->sole();
    $resident->markEmailAsVerified();
    $this->actingAs($resident)->get('/condominio/residentes')->assertForbidden();
});
