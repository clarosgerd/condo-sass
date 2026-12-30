<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\CreateCondominium;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * K1 (ACC-01): puntos de acceso del condominio.
 */

beforeEach(function () {
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create();
    app(EnsureDefaultAccessPoint::class)->handle($this->condominium->id);

    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
    $this->points = fn () => $this->tenant->run($this->condominium->id, fn () => AccessPoint::query()->orderBy('id')->get());
});

it('un condominio nuevo nace con el punto de acceso General', function () {
    $condominium = app(CreateCondominium::class)->handle(Organization::factory()->create(), [
        'name' => 'Nuevo', 'country' => 'BO', 'currency' => 'BOB', 'timezone' => 'America/La_Paz', 'unit_label' => 'vivienda',
    ]);

    $point = $this->tenant->run($condominium->id, fn () => AccessPoint::query()->sole());

    expect($point->name)->toBe('General')->and($point->is_active)->toBeTrue();
});

it('asegurar el punto por defecto es idempotente', function () {
    app(EnsureDefaultAccessPoint::class)->handle($this->condominium->id);

    expect(($this->points)())->toHaveCount(1);
});

it('los permisos de portería van al administrador, el directorio y el guardia', function () {
    expect(CondominiumRole::Admin->permissions())->toContain(Permission::AccessRegister, Permission::AccessView, Permission::AccessManage)
        ->and(CondominiumRole::Board->permissions())->toContain(Permission::AccessView)
        ->and(CondominiumRole::Board->permissions())->not->toContain(Permission::AccessManage)
        ->and(CondominiumRole::Guard->permissions())->toBe([Permission::AccessRegister, Permission::AlarmsRespond, Permission::LostFoundPost, Permission::LostFoundManage, Permission::HouseholdView, Permission::TasksRequest]);
});

it('la administración lista, crea y edita puntos de acceso', function () {
    $admin = ($this->as)(CondominiumRole::Admin);

    $admin->post('/condominio/porteria/puntos-de-acceso', ['name' => '  Vehicular  '])
        ->assertRedirect('/condominio/porteria/puntos-de-acceso')->assertSessionHasNoErrors();

    $vehicular = ($this->points)()->firstWhere('name', 'Vehicular');
    expect($vehicular)->not->toBeNull()->and($vehicular->is_active)->toBeTrue();

    $admin->put("/condominio/porteria/puntos-de-acceso/{$vehicular->id}", ['name' => 'Portón vehicular', 'is_active' => false])
        ->assertSessionHasNoErrors();

    $admin->get('/condominio/porteria/puntos-de-acceso')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('condominium/access/points/index')
        ->has('points', 2)
        ->where('points.0.name', 'General')
        ->where('points.0.is_active', true)
        ->where('points.1.name', 'Portón vehicular')
        ->where('points.1.is_active', false));

    $events = DB::table('activity_log')->where('subject_type', $vehicular->getMorphClass())->where('subject_id', $vehicular->id)
        ->orderBy('id')->pluck('event')->all();
    expect($events)->toBe(['created', 'updated']);
});

it('el nombre es único en el condominio sin distinguir mayúsculas', function () {
    $admin = ($this->as)(CondominiumRole::Admin);

    $admin->post('/condominio/porteria/puntos-de-acceso', ['name' => 'GENERAL'])
        ->assertSessionHasErrors(['name' => 'Ya hay un punto de acceso con ese nombre.']);

    $general = ($this->points)()->sole();
    $admin->put("/condominio/porteria/puntos-de-acceso/{$general->id}", ['name' => 'general', 'is_active' => true])
        ->assertSessionHasNoErrors();

    // Otro condominio puede usar el mismo nombre.
    $other = Condominium::factory()->create();
    app(EnsureDefaultAccessPoint::class)->handle($other->id);
    expect($this->tenant->run($other->id, fn () => AccessPoint::query()->sole()->name))->toBe('General');

    // La base también lo impide.
    expect(fn () => DB::transaction(fn () => DB::table('access_points')->insert([
        'condominium_id' => $this->condominium->id, 'name' => 'GENERAL', 'is_active' => true,
    ])))->toThrow(QueryException::class);
});

it('no deja desactivar el último punto activo', function () {
    $admin = ($this->as)(CondominiumRole::Admin);
    $general = ($this->points)()->sole();

    $admin->put("/condominio/porteria/puntos-de-acceso/{$general->id}", ['name' => 'General', 'is_active' => false])
        ->assertSessionHasErrors(['is_active' => 'Portería necesita al menos un punto de acceso activo.']);

    expect($general->fresh()?->is_active)->toBeTrue();

    $admin->post('/condominio/porteria/puntos-de-acceso', ['name' => 'Peatonal'])->assertSessionHasNoErrors();
    $admin->put("/condominio/porteria/puntos-de-acceso/{$general->id}", ['name' => 'General', 'is_active' => false])
        ->assertSessionHasNoErrors();

    expect(($this->points)()->where('is_active', true)->pluck('name')->all())->toBe(['Peatonal']);
});

it('solo la administración configura los puntos', function (CondominiumRole $role) {
    $user = ($this->as)($role);
    $general = ($this->points)()->sole();

    $user->get('/condominio/porteria/puntos-de-acceso')->assertForbidden();
    $user->post('/condominio/porteria/puntos-de-acceso', ['name' => 'Otro'])->assertForbidden();
    $user->put("/condominio/porteria/puntos-de-acceso/{$general->id}", ['name' => 'Otro'])->assertForbidden();
})->with([CondominiumRole::Board, CondominiumRole::Accountant, CondominiumRole::Guard, CondominiumRole::Owner]);

it('no se edita un punto de otro condominio', function () {
    $other = Condominium::factory()->create();
    app(EnsureDefaultAccessPoint::class)->handle($other->id);
    $foreign = $this->tenant->run($other->id, fn () => AccessPoint::query()->sole());

    ($this->as)(CondominiumRole::Admin)
        ->put("/condominio/porteria/puntos-de-acceso/{$foreign->id}", ['name' => 'Tomado'])
        ->assertNotFound();

    expect($this->tenant->run($other->id, fn () => AccessPoint::query()->sole()->name))->toBe('General');
});
