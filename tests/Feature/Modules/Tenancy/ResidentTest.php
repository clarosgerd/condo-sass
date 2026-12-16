<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Enums\ResidentRelation;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * C4: residentes por vivienda.
 */

beforeEach(function () {
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create();
    $this->admin = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $this->admin, CondominiumRole::Admin);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);
    $this->unit = ($this->inCondo)(fn () => Unit::factory()->create(['code' => 'A-101']));
    $this->residentsUrl = "/condominio/viviendas/{$this->unit->id}/residentes";
});

function residentPayload(array $overrides = []): array
{
    return ['name' => 'Ana Pérez', 'email' => 'ana@ejemplo.bo', 'relation' => 'owner', ...$overrides];
}

function rolesIn(int $condominiumId, User $user): array
{
    return DB::table('model_has_roles')
        ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
        ->where('model_has_roles.model_id', $user->id)
        ->where('model_has_roles.condominium_id', $condominiumId)
        ->orderBy('roles.name')
        ->pluck('roles.name')
        ->all();
}

it('una vivienda tiene varios residentes; a quien no tiene cuenta se le crea una', function () {
    $existing = User::factory()->create(['email' => 'luis@ejemplo.bo', 'name' => 'Luis']);

    $this->actingAs($this->admin)->post($this->residentsUrl, residentPayload(['is_primary' => '1', 'is_billing_contact' => '1']))
        ->assertRedirect("/condominio/viviendas/{$this->unit->id}");
    $this->actingAs($this->admin)->post($this->residentsUrl, residentPayload(['name' => 'Otro nombre', 'email' => 'LUIS@ejemplo.bo', 'relation' => 'tenant']))
        ->assertRedirect();

    $residents = ($this->inCondo)(fn () => UnitResident::query()->with('user')->orderBy('id')->get());
    $ana = User::query()->where('email', 'ana@ejemplo.bo')->sole();

    expect($residents)->toHaveCount(2)
        ->and($residents[0]->user->is($ana))->toBeTrue()
        ->and($residents[0]->is_primary)->toBeTrue()
        ->and($residents[0]->is_billing_contact)->toBeTrue()
        ->and($residents[1]->user->is($existing))->toBeTrue()
        ->and($existing->fresh()?->name)->toBe('Luis')
        ->and($residents[1]->relation)->toBe(ResidentRelation::Tenant);

    $this->actingAs($this->admin)->get("/condominio/viviendas/{$this->unit->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/units/show')
            ->has('residents', 2)
            ->where('residents.0.name', 'Ana Pérez')
            ->where('can.manageResidents', true));
});

it('ser residente da acceso al condominio con el rol de su relación', function () {
    $this->actingAs($this->admin)->post($this->residentsUrl, residentPayload())->assertRedirect();
    $ana = User::query()->where('email', 'ana@ejemplo.bo')->sole();

    expect(rolesIn($this->condominium->id, $ana))->toBe(['owner'])
        ->and(Membership::query()->where('user_id', $ana->id)->sole()->status)->toBe(Membership::STATUS_ACTIVE)
        ->and($ana->hasVerifiedEmail())->toBeFalse();

    // La cuenta nueva entra después de verificar su correo, como cualquier otra.
    $ana->markEmailAsVerified();

    $this->actingAs($ana)->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('tenant.id', $this->condominium->id));
});

it('cambiar la relación cambia el rol y quitarlo de su última vivienda le saca el acceso', function () {
    $this->actingAs($this->admin)->post($this->residentsUrl, residentPayload())->assertRedirect();
    $ana = User::query()->where('email', 'ana@ejemplo.bo')->sole();
    $resident = ($this->inCondo)(fn () => UnitResident::query()->sole());

    $this->actingAs($this->admin)->put("{$this->residentsUrl}/{$resident->id}", ['relation' => 'family'])->assertRedirect();
    expect(rolesIn($this->condominium->id, $ana))->toBe(['tenant']);

    $this->actingAs($this->admin)->delete("{$this->residentsUrl}/{$resident->id}")->assertRedirect();

    expect(rolesIn($this->condominium->id, $ana))->toBe([])
        ->and(Membership::query()->where('user_id', $ana->id)->sole()->status)->toBe(Membership::STATUS_INACTIVE)
        ->and(User::query()->whereKey($ana->id)->exists())->toBeTrue();

    $this->actingAs($ana)->get('/condominio/viviendas')->assertForbidden();
});

it('quitar a un residente que además es personal no le saca el acceso ni su otro rol', function () {
    app(AddMember::class)->handle($this->condominium, $this->admin, CondominiumRole::Admin);
    $this->actingAs($this->admin)->post($this->residentsUrl, residentPayload(['email' => $this->admin->email]))->assertRedirect();

    expect(rolesIn($this->condominium->id, $this->admin))->toBe(['admin', 'owner']);

    $resident = ($this->inCondo)(fn () => UnitResident::query()->sole());
    $this->actingAs($this->admin)->delete("{$this->residentsUrl}/{$resident->id}")->assertRedirect();

    expect(rolesIn($this->condominium->id, $this->admin))->toBe(['admin'])
        ->and(Membership::query()->where('user_id', $this->admin->id)->sole()->status)->toBe(Membership::STATUS_ACTIVE);
});

it('un solo residente principal y un solo contacto de cobro por vivienda', function () {
    $this->actingAs($this->admin)->post($this->residentsUrl, residentPayload(['is_primary' => '1', 'is_billing_contact' => '1']));
    $this->actingAs($this->admin)->post($this->residentsUrl, residentPayload(['email' => 'beto@ejemplo.bo', 'is_primary' => '1']));

    $residents = ($this->inCondo)(fn () => UnitResident::query()->with('user')->orderBy('id')->get());

    expect($residents[0]->is_primary)->toBeFalse()
        ->and($residents[0]->is_billing_contact)->toBeTrue()
        ->and($residents[1]->is_primary)->toBeTrue();

    $this->actingAs($this->admin)->put("{$this->residentsUrl}/{$residents[1]->id}", ['relation' => 'owner', 'is_billing_contact' => '1']);
    $residents = ($this->inCondo)(fn () => UnitResident::query()->orderBy('id')->get());

    expect($residents[0]->is_billing_contact)->toBeFalse()
        ->and($residents[1]->is_billing_contact)->toBeTrue()
        ->and($residents[1]->is_primary)->toBeFalse();
});

it('no repite a la misma persona en una vivienda y valida los datos', function () {
    $this->actingAs($this->admin)->post($this->residentsUrl, residentPayload())->assertRedirect();
    $this->actingAs($this->admin)->post($this->residentsUrl, residentPayload(['relation' => 'tenant']))
        ->assertSessionHasErrors(['email' => 'Esa persona ya figura en esta unidad.']);

    $this->actingAs($this->admin)->post($this->residentsUrl, ['name' => '', 'email' => 'x', 'relation' => 'primo'])
        ->assertSessionHasErrors(['name', 'email', 'relation']);

    $resident = ($this->inCondo)(fn () => UnitResident::query()->sole());
    $this->actingAs($this->admin)->put("{$this->residentsUrl}/{$resident->id}", ['relation' => 'owner', 'since' => '2026-05-01', 'until' => '2026-01-01'])
        ->assertSessionHasErrors('until');
});

it('el residente tiene que ser de la vivienda de la ruta', function () {
    $other = ($this->inCondo)(fn () => Unit::factory()->create());
    $this->actingAs($this->admin)->post($this->residentsUrl, residentPayload())->assertRedirect();
    $resident = ($this->inCondo)(fn () => UnitResident::query()->sole());

    $this->actingAs($this->admin)->get("/condominio/viviendas/{$other->id}/residentes/{$resident->id}/editar")->assertNotFound();
    $this->actingAs($this->admin)->delete("/condominio/viviendas/{$other->id}/residentes/{$resident->id}")->assertNotFound();

    expect(($this->inCondo)(fn () => UnitResident::query()->count()))->toBe(1);
});

it('directorio ve los residentes pero no los gestiona', function () {
    $board = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $board, CondominiumRole::Board);
    $this->actingAs($this->admin)->post($this->residentsUrl, residentPayload())->assertRedirect();
    $resident = ($this->inCondo)(fn () => UnitResident::query()->sole());

    $this->actingAs($board)->get("/condominio/viviendas/{$this->unit->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('residents', 1)->where('can.manageResidents', false));

    $this->actingAs($board)->get("{$this->residentsUrl}/agregar")->assertForbidden();
    $this->actingAs($board)->post($this->residentsUrl, residentPayload(['email' => 'z@ejemplo.bo']))->assertForbidden();
    $this->actingAs($board)->put("{$this->residentsUrl}/{$resident->id}", ['relation' => 'tenant'])->assertForbidden();
    $this->actingAs($board)->delete("{$this->residentsUrl}/{$resident->id}")->assertForbidden();
});
