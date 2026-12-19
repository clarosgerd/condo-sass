<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\SuspendOrganization;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Membership;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * B4: selector de condominio.
 */

beforeEach(function () {
    [$this->a, $this->b] = [
        Condominium::factory()->create(['name' => 'Alameda']),
        Condominium::factory()->create(['name' => 'Bosque']),
    ];
    $this->user = User::factory()->create();
    app(AddMember::class)->handle($this->a, $this->user, CondominiumRole::Admin);
    app(AddMember::class)->handle($this->b, $this->user, CondominiumRole::Board);
});

it('lista los condominios a los que puede cambiar', function () {
    $this->actingAs($this->user)->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->where('condominiums.0.name', 'Alameda')
            ->where('condominiums.1.name', 'Bosque')
            ->where('condominiums.0.organization', $this->a->organization->name)
            ->where('tenant.id', $this->a->id));
});

it('cambia el condominio activo sin cerrar sesión, y los permisos con él', function () {
    $this->actingAs($this->user)->get('/condominio/ajustes')->assertOk();

    $this->actingAs($this->user)->post("/condominio/cambiar/{$this->b->id}")
        ->assertRedirect('/dashboard')
        ->assertSessionHas(ResolveCondominium::SESSION_KEY, $this->b->id);

    $this->actingAs($this->user)->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('tenant.id', $this->b->id)->where('tenant.name', 'Bosque'));
    $this->actingAs($this->user)->get('/condominio/ajustes')->assertForbidden();
    $this->actingAs($this->user)->get('/condominio/viviendas')->assertOk();

    $this->actingAs($this->user)->post("/condominio/cambiar/{$this->a->id}");
    $this->actingAs($this->user)->get('/condominio/ajustes')->assertOk();
});

it('no deja cambiar a un condominio ajeno, inactivo o de una administradora suspendida', function () {
    $foreign = Condominium::factory()->create();
    $this->actingAs($this->user)->post("/condominio/cambiar/{$foreign->id}")->assertForbidden();

    Membership::query()->where('user_id', $this->user->id)->where('condominium_id', $this->b->id)
        ->update(['status' => Membership::STATUS_INACTIVE]);
    $this->actingAs($this->user)->post("/condominio/cambiar/{$this->b->id}")->assertForbidden();

    $c = Condominium::factory()->create();
    app(AddMember::class)->handle($c, $this->user, CondominiumRole::Admin);
    app(SuspendOrganization::class)->handle($c->organization);
    $this->actingAs($this->user)->post("/condominio/cambiar/{$c->id}")->assertForbidden();

    $this->actingAs($this->user)->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->has('condominiums', 1)->where('tenant.id', $this->a->id));
});

it('quien no tiene condominios ve la lista vacía', function () {
    $this->actingAs(User::factory()->create())->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('condominiums', [])->where('tenant', null));
});
