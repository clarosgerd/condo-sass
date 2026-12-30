<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * C2: condominios. El superadmin los da de alta y edita; el administrador edita los ajustes del
 * condominio activo.
 */

beforeEach(function () {
    $this->superadmin = User::factory()->superadmin()->create();
    $this->organization = Organization::factory()->create();
});

function validCondominium(array $overrides = []): array
{
    return [
        'name' => 'Torres del Sur',
        'country' => 'BO',
        'currency' => 'BOB',
        'timezone' => 'America/La_Paz',
        'unit_label' => 'departamento',
        'address' => 'Av. Arce 123',
        ...$overrides,
    ];
}

it('el superadmin crea un condominio; la moneda por defecto del formulario es BOB', function () {
    $this->actingAs($this->superadmin)
        ->get("/plataforma/organizaciones/{$this->organization->id}/condominios/crear")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('platform/condominiums/create')
            ->where('options.currencies', ['BOB', 'USD'])
            ->has('options.timezones'));

    $this->actingAs($this->superadmin)
        ->post("/plataforma/organizaciones/{$this->organization->id}/condominios", validCondominium(['address' => '  ']))
        ->assertRedirect("/plataforma/organizaciones/{$this->organization->id}/editar");

    $condominium = Condominium::query()->sole();

    expect($condominium->organization_id)->toBe($this->organization->id)
        ->and($condominium->currency)->toBe('BOB')
        ->and($condominium->unit_label)->toBe('departamento')
        ->and($condominium->address)->toBeNull();
});

it('un condominio nuevo sin moneda indicada queda en BOB', function () {
    $condominium = $this->organization->condominiums()->create(['name' => 'Sin moneda']);

    expect($condominium->refresh()->currency)->toBe('BOB')
        ->and($condominium->timezone)->toBe('America/La_Paz');
});

it('al crear, puede asignar su primer administrador', function () {
    $admin = User::factory()->create(['email' => 'admin@torres.bo']);

    $this->actingAs($this->superadmin)
        ->post("/plataforma/organizaciones/{$this->organization->id}/condominios", validCondominium(['admin_email' => 'admin@torres.bo']))
        ->assertRedirect();

    $condominium = Condominium::query()->sole();

    expect(Membership::query()->where('user_id', $admin->id)->where('condominium_id', $condominium->id)->exists())->toBeTrue();

    $this->actingAs($admin)->get('/condominio/ajustes')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/settings')
            ->where('condominium.id', $condominium->id)
            ->where('tenant.id', $condominium->id)
            ->where('tenant.permissions', fn ($permissions) => collect($permissions)->contains(Permission::CondominiumUpdate->value)));
});

it('valida moneda, zona horaria, etiqueta y administrador', function () {
    $this->actingAs($this->superadmin)
        ->post("/plataforma/organizaciones/{$this->organization->id}/condominios", validCondominium([
            'currency' => 'EUR',
            'timezone' => 'Marte/Olympus',
            'unit_label' => 'nave',
            'admin_email' => 'nadie@ejemplo.bo',
        ]))
        ->assertSessionHasErrors(['currency', 'timezone', 'unit_label', 'admin_email']);

    expect(Condominium::query()->count())->toBe(0);
});

it('el superadmin edita un condominio', function () {
    $condominium = Condominium::factory()->create(['organization_id' => $this->organization->id]);

    $this->actingAs($this->superadmin)->get("/plataforma/condominios/{$condominium->id}/editar")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('platform/condominiums/edit'));

    $this->actingAs($this->superadmin)
        ->put("/plataforma/condominios/{$condominium->id}", validCondominium(['currency' => 'USD']))
        ->assertRedirect();

    expect($condominium->refresh()->currency)->toBe('USD')
        ->and($condominium->organization_id)->toBe($this->organization->id);
});

it('el administrador edita los ajustes de su condominio activo', function () {
    $condominium = Condominium::factory()->create(['organization_id' => $this->organization->id]);
    $admin = User::factory()->create();
    app(AddMember::class)->handle($condominium, $admin, CondominiumRole::Admin);

    $this->actingAs($admin)->put('/condominio/ajustes', validCondominium(['name' => 'Nombre nuevo']))
        ->assertRedirect('/condominio/ajustes');

    expect($condominium->refresh()->name)->toBe('Nombre nuevo');
});

it('los demás roles no editan los ajustes del condominio', function (CondominiumRole $role) {
    $condominium = Condominium::factory()->create(['organization_id' => $this->organization->id]);
    $user = User::factory()->create();
    app(AddMember::class)->handle($condominium, $user, $role);

    $this->actingAs($user)->get('/condominio/ajustes')->assertForbidden();
    $this->actingAs($user)->put('/condominio/ajustes', validCondominium(['name' => 'Hackeado']))->assertForbidden();

    expect($condominium->refresh()->name)->not->toBe('Hackeado');
})->with(array_values(array_filter(CondominiumRole::cases(), fn (CondominiumRole $r) => $r !== CondominiumRole::Admin)));

it('el administrador de un condominio no edita otro ni entra a la plataforma', function () {
    [$a, $b] = Condominium::factory()->count(2)->create(['organization_id' => $this->organization->id]);
    $admin = User::factory()->create();
    app(AddMember::class)->handle($a, $admin, CondominiumRole::Admin);

    $this->actingAs($admin)->get("/plataforma/condominios/{$b->id}/editar")->assertForbidden();
    $this->actingAs($admin)->put("/plataforma/condominios/{$b->id}", validCondominium(['name' => 'Ajeno']))->assertForbidden();
    $this->actingAs($admin)->post("/plataforma/organizaciones/{$this->organization->id}/condominios", validCondominium())->assertForbidden();

    // Ni siquiera el propio por la ruta de plataforma, si la sesión apunta al otro.
    $this->actingAs($admin)->withSession([ResolveCondominium::SESSION_KEY => $b->id])
        ->get('/condominio/ajustes')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('condominium.id', $a->id));

    expect($b->refresh()->name)->not->toBe('Ajeno')
        ->and(Condominium::query()->count())->toBe(2);
});

it('el inicio funciona con y sin condominio y comparte el condominio activo', function () {
    $condominium = Condominium::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Jardines']);
    $owner = User::factory()->create();
    app(AddMember::class)->handle($condominium, $owner, CondominiumRole::Owner);

    $this->actingAs($this->superadmin)->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('tenant', null)->where('auth.isSuperadmin', true));

    $this->actingAs(User::factory()->create())->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('tenant', null));

    $this->actingAs($owner)->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('tenant.name', 'Jardines')
            ->where('tenant.permissions', ['alarms.raise', 'household.register', 'lost_found.post', 'polls.vote', 'reservations.request', 'suppliers.directory', 'tasks.request'])
            ->where('auth.isSuperadmin', false));

    expect(app(TenantContext::class)->has())->toBeFalse();
});
