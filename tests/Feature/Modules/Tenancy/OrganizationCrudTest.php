<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Plan;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * C1: administradoras, solo superadmin.
 */

beforeEach(function () {
    $this->superadmin = User::factory()->superadmin()->create();
});

it('lista las administradoras con su cantidad de condominios', function () {
    $organization = Organization::factory()->create(['name' => 'Gestora Andina']);
    Condominium::factory()->count(2)->create(['organization_id' => $organization->id]);

    $this->actingAs($this->superadmin)->get('/plataforma/organizaciones')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('platform/organizations/index')
            ->where('organizations.data.0.name', 'Gestora Andina')
            ->where('organizations.data.0.condominiums_count', 2)
            ->where('organizations.data.0.status', 'active'));
});

it('crea una administradora normalizando los datos', function () {
    $plan = Plan::factory()->create();

    $this->actingAs($this->superadmin)->post('/plataforma/organizaciones', [
        'name' => '  Gestora Andina ',
        'country' => 'bo',
        'plan_id' => (string) $plan->id,
        'contact_email' => 'Contacto@Andina.BO',
    ])->assertRedirect();

    $organization = Organization::query()->sole();

    expect($organization->name)->toBe('Gestora Andina')
        ->and($organization->country)->toBe('BO')
        ->and($organization->contact_email)->toBe('contacto@andina.bo')
        ->and($organization->plan_id)->toBe($plan->id)
        ->and($organization->status)->toBe(OrganizationStatus::Active);
});

it('valida los datos de la administradora', function () {
    $this->actingAs($this->superadmin)
        ->post('/plataforma/organizaciones', ['name' => '', 'country' => 'BOL', 'contact_email' => 'no-es-correo'])
        ->assertSessionHasErrors(['name', 'country', 'contact_email']);

    expect(Organization::query()->count())->toBe(0);
});

it('edita una administradora sin tocar su estado', function () {
    $organization = Organization::factory()->suspended()->create();

    $this->actingAs($this->superadmin)->put("/plataforma/organizaciones/{$organization->id}", [
        'name' => 'Nuevo nombre',
        'country' => 'PE',
    ])->assertRedirect("/plataforma/organizaciones/{$organization->id}/editar");

    $organization->refresh();

    expect($organization->name)->toBe('Nuevo nombre')
        ->and($organization->country)->toBe('PE')
        ->and($organization->status)->toBe(OrganizationStatus::Suspended);
});

it('muestra la administradora con sus condominios', function () {
    $organization = Organization::factory()->create();
    Condominium::factory()->create(['organization_id' => $organization->id, 'name' => 'Torres del Sur']);

    $this->actingAs($this->superadmin)->get("/plataforma/organizaciones/{$organization->id}/editar")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('platform/organizations/edit')
            ->where('organization.id', $organization->id)
            ->where('condominiums.0.name', 'Torres del Sur'));
});

it('una administradora suspendida deja afuera a sus usuarios y al reactivarla vuelven a entrar', function () {
    $condominium = Condominium::factory()->create();
    $admin = User::factory()->create();
    app(AddMember::class)->handle($condominium, $admin, CondominiumRole::Admin);

    $this->actingAs($admin)->get('/condominio/ajustes')->assertOk();

    $this->actingAs($this->superadmin)
        ->post("/plataforma/organizaciones/{$condominium->organization_id}/suspender")->assertRedirect();
    $this->actingAs($admin)->get('/condominio/ajustes')->assertForbidden();

    $this->actingAs($this->superadmin)
        ->post("/plataforma/organizaciones/{$condominium->organization_id}/activar")->assertRedirect();
    $this->actingAs($admin)->get('/condominio/ajustes')->assertOk();
});

it('nadie más que el superadmin entra a las administradoras', function (string $method, string $uri) {
    $organization = Organization::factory()->create();
    $condominium = Condominium::factory()->create(['organization_id' => $organization->id]);
    $admin = User::factory()->create();
    app(AddMember::class)->handle($condominium, $admin, CondominiumRole::Admin);

    $uri = str_replace('{id}', (string) $organization->id, $uri);

    $this->actingAs($admin)->call($method, $uri, ['name' => 'X', 'country' => 'BO'])->assertForbidden();

    expect($organization->fresh()?->status)->toBe(OrganizationStatus::Active);
})->with([
    ['GET', '/plataforma/organizaciones'],
    ['GET', '/plataforma/organizaciones/crear'],
    ['POST', '/plataforma/organizaciones'],
    ['GET', '/plataforma/organizaciones/{id}/editar'],
    ['PUT', '/plataforma/organizaciones/{id}'],
    ['POST', '/plataforma/organizaciones/{id}/suspender'],
]);

it('exige iniciar sesión', function () {
    $this->get('/plataforma/organizaciones')->assertRedirect('/login');
});
