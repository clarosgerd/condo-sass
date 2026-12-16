<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Shared\Tenancy\TenantContext;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * B8: el administrador del condominio A no ve ni toca viviendas ni residentes del B, aunque
 * conozca los ids. Plantilla para cada recurso nuevo (08-fase-0-backlog.md §5).
 */

beforeEach(function () {
    $tenant = app(TenantContext::class);
    [$this->a, $this->b] = Condominium::factory()->count(2)->create();
    $this->adminA = User::factory()->create();
    app(AddMember::class)->handle($this->a, $this->adminA, CondominiumRole::Admin);

    $this->unitB = $tenant->run($this->b->id, fn () => Unit::factory()->create(['code' => 'B-101']));
    $this->residentB = $tenant->run($this->b->id, fn () => UnitResident::query()->create([
        'unit_id' => $this->unitB->id, 'user_id' => User::factory()->create()->id,
    ]));
    $tenant->run($this->a->id, fn () => Unit::factory()->create(['code' => 'A-101']));

    $this->asAdminA = fn () => $this->actingAs($this->adminA)->withSession([ResolveCondominium::SESSION_KEY => $this->a->id]);
});

it('no muestra viviendas de otro condominio', function () {
    ($this->asAdminA)()->get('/condominio/viviendas')
        ->assertInertia(fn (Assert $page) => $page->where('units.total', 1)->where('units.data.0.code', 'A-101'));

    ($this->asAdminA)()->get('/condominio/viviendas?q=B-101')
        ->assertInertia(fn (Assert $page) => $page->where('units.total', 0));
});

it('no abre, edita ni borra una vivienda de otro condominio', function () {
    $id = $this->unitB->id;

    ($this->asAdminA)()->get("/condominio/viviendas/{$id}")->assertNotFound();
    ($this->asAdminA)()->get("/condominio/viviendas/{$id}/editar")->assertNotFound();
    ($this->asAdminA)()->put("/condominio/viviendas/{$id}", ['code' => 'ROBADA', 'type' => 'dwelling'])->assertNotFound();
    ($this->asAdminA)()->delete("/condominio/viviendas/{$id}")->assertNotFound();

    $unit = app(TenantContext::class)->run($this->b->id, fn () => $this->unitB->fresh());
    expect($unit?->code)->toBe('B-101');
});

it('no agrega, edita ni quita residentes de otro condominio', function () {
    $unitId = $this->unitB->id;
    $residentId = $this->residentB->id;

    ($this->asAdminA)()->post("/condominio/viviendas/{$unitId}/residentes", ['name' => 'X', 'email' => 'x@x.bo', 'relation' => 'owner'])
        ->assertNotFound();
    ($this->asAdminA)()->put("/condominio/viviendas/{$unitId}/residentes/{$residentId}", ['relation' => 'tenant'])->assertNotFound();
    ($this->asAdminA)()->delete("/condominio/viviendas/{$unitId}/residentes/{$residentId}")->assertNotFound();

    expect(app(TenantContext::class)->run($this->b->id, fn () => UnitResident::query()->count()))->toBe(1);
});

it('no puede mover el residente a una vivienda propia usando el id del otro', function () {
    $unitA = app(TenantContext::class)->run($this->a->id, fn () => Unit::query()->sole());

    ($this->asAdminA)()->put("/condominio/viviendas/{$unitA->id}/residentes/{$this->residentB->id}", ['relation' => 'tenant'])
        ->assertNotFound();
});
