<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Enums\UnitType;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * D8: panel del superadmin: planes por cantidad de viviendas y uso con contadores.
 */

beforeEach(function () {
    $this->superadmin = User::factory()->superadmin()->create();
    $this->tenant = app(TenantContext::class);
});

/** Crea `$count` unidades del tipo dado en el condominio. */
function unitsIn(Condominium $condominium, int $count, UnitType $type = UnitType::Dwelling, bool $active = true): void
{
    app(TenantContext::class)->run($condominium->id, fn () => Unit::factory()->count($count)->create(['type' => $type, 'is_active' => $active]));
}

it('lista las administradoras con viviendas facturables, residentes, usuarios y su plan', function () {
    $plan = Plan::factory()->create(['name' => 'Hasta 5', 'max_units' => 5]);
    $andina = Organization::factory()->create(['name' => 'Andina', 'plan_id' => $plan->id]);
    [$torres, $jardines] = Condominium::factory()->count(2)->create(['organization_id' => $andina->id]);

    unitsIn($torres, 3);
    unitsIn($jardines, 2, UnitType::Commercial);
    unitsIn($jardines, 4, UnitType::Common);         // no cuentan
    unitsIn($jardines, 1, active: false);             // no cuenta

    $this->tenant->run($torres->id, function () {
        $unit = Unit::query()->firstOrFail();
        app(AddResident::class)->handle($unit, ['name' => 'Ana', 'email' => 'ana@ejemplo.bo', 'relation' => 'owner']);
        app(AddResident::class)->handle($unit, ['name' => 'Luis', 'email' => 'luis@ejemplo.bo', 'relation' => 'tenant']);
    });
    $this->tenant->run($jardines->id, function () use ($jardines) {
        $unit = Unit::query()->where('type', UnitType::Commercial)->firstOrFail();
        // Ana también vive en Jardines: cuenta una sola vez.
        app(AddResident::class)->handle($unit, ['name' => 'Ana', 'email' => 'ana@ejemplo.bo', 'relation' => 'owner']);
        app(AddMember::class)->handle($jardines, User::factory()->create(), CondominiumRole::Admin);
    });

    Organization::factory()->create(['name' => 'Bolívar']);

    $this->actingAs($this->superadmin)->get('/plataforma/organizaciones')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('platform/organizations/index')
            ->where('organizations.data.0.name', 'Andina')
            ->where('organizations.data.0.plan', 'Hasta 5')
            ->where('organizations.data.0.condominiums_count', 2)
            ->where('organizations.data.0.units_count', 5)
            ->where('organizations.data.0.max_units', 5)
            ->where('organizations.data.0.exceeds_plan', false)
            ->where('organizations.data.0.residents_count', 2)
            ->where('organizations.data.0.users_count', 3)
            ->where('organizations.data.1.name', 'Bolívar')
            ->where('organizations.data.1.units_count', 0)
            ->where('organizations.data.1.plan', null)
            ->where('totals.organizations', 2)
            ->where('totals.condominiums', 2)
            ->where('totals.units', 5)
            ->where('totals.residents', 2)
            ->where('totals.exceeding', 0));
});

it('marca la administradora que supera el tope y se puede ordenar por viviendas', function () {
    $plan = Plan::factory()->create(['max_units' => 2]);
    $grande = Organization::factory()->create(['name' => 'Grande', 'plan_id' => $plan->id]);
    unitsIn(Condominium::factory()->create(['organization_id' => $grande->id]), 3);
    $chica = Organization::factory()->create(['name' => 'Chica', 'plan_id' => $plan->id]);
    unitsIn(Condominium::factory()->create(['organization_id' => $chica->id]), 1);

    $this->actingAs($this->superadmin)->get('/plataforma/organizaciones?sort=units&direction=desc')
        ->assertInertia(fn (Assert $page) => $page
            ->where('organizations.data.0.name', 'Grande')
            ->where('organizations.data.0.exceeds_plan', true)
            ->where('organizations.data.1.exceeds_plan', false)
            ->where('totals.exceeding', 1));

    $this->actingAs($this->superadmin)->get("/plataforma/organizaciones/{$grande->id}/editar")
        ->assertInertia(fn (Assert $page) => $page
            ->where('usage.units_count', 3)
            ->where('usage.exceeds_plan', true));
});

it('crea, edita y borra planes; el precio se guarda en centavos', function () {
    $this->actingAs($this->superadmin)->post('/plataforma/planes', [
        'name' => ' Hasta 150 ', 'max_units' => '150', 'monthly_price' => '1250.5', 'is_active' => '1',
    ])->assertRedirect('/plataforma/planes');

    $plan = Plan::query()->sole();
    expect($plan->name)->toBe('Hasta 150')
        ->and($plan->max_units)->toBe(150)
        ->and($plan->monthly_price)->toBe(125050)
        ->and($plan->is_active)->toBeTrue();

    $this->actingAs($this->superadmin)->get("/plataforma/planes/{$plan->id}/editar")
        ->assertInertia(fn (Assert $page) => $page->component('platform/plans/edit')->where('plan.monthly_price_input', '1250.50'));

    $this->actingAs($this->superadmin)->put("/plataforma/planes/{$plan->id}", ['name' => 'Ilimitado', 'max_units' => '', 'monthly_price' => ''])
        ->assertRedirect('/plataforma/planes');

    $plan->refresh();
    expect($plan->max_units)->toBeNull()->and($plan->monthly_price)->toBeNull()->and($plan->is_active)->toBeFalse();

    $this->actingAs($this->superadmin)->delete("/plataforma/planes/{$plan->id}")->assertRedirect('/plataforma/planes');
    expect(Plan::query()->count())->toBe(0);
});

it('valida el plan', function () {
    Plan::factory()->create(['name' => 'Básico']);

    $this->actingAs($this->superadmin)
        ->post('/plataforma/planes', ['name' => 'Básico', 'max_units' => '0', 'monthly_price' => '12,50'])
        ->assertSessionHasErrors(['name', 'max_units', 'monthly_price']);
});

it('no borra un plan en uso', function () {
    $plan = Plan::factory()->create();
    Organization::factory()->create(['plan_id' => $plan->id]);

    $this->actingAs($this->superadmin)->delete("/plataforma/planes/{$plan->id}")->assertForbidden();

    expect(Plan::query()->count())->toBe(1);
});

it('el selector de plan ofrece los activos y el que ya tiene', function () {
    Plan::factory()->create(['name' => 'Activo']);
    $viejo = Plan::factory()->create(['name' => 'Viejo', 'is_active' => false]);
    Plan::factory()->create(['name' => 'Otro viejo', 'is_active' => false]);
    $organization = Organization::factory()->create(['plan_id' => $viejo->id]);

    $this->actingAs($this->superadmin)->get('/plataforma/organizaciones/crear')
        ->assertInertia(fn (Assert $page) => $page->where('plans', fn ($plans) => collect($plans)->pluck('name')->all() === ['Activo']));

    $this->actingAs($this->superadmin)->get("/plataforma/organizaciones/{$organization->id}/editar")
        ->assertInertia(fn (Assert $page) => $page->where('plans', fn ($plans) => collect($plans)->pluck('name')->sort()->values()->all() === ['Activo', 'Viejo']));
});

it('solo el superadmin entra a los planes', function () {
    $user = User::factory()->create();
    $plan = Plan::factory()->create();

    $this->actingAs($user)->get('/plataforma/planes')->assertForbidden();
    $this->actingAs($user)->post('/plataforma/planes', ['name' => 'X'])->assertForbidden();
    $this->actingAs($user)->put("/plataforma/planes/{$plan->id}", ['name' => 'X'])->assertForbidden();
    $this->actingAs($user)->delete("/plataforma/planes/{$plan->id}")->assertForbidden();

    $this->actingAs($this->superadmin)->get('/plataforma/planes')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('platform/plans/index')->where('plans.0.organizations_count', 0));
});

it('la administración ve el aviso de plan superado, sin bloquear el alta', function () {
    $plan = Plan::factory()->create(['name' => 'Hasta 1', 'max_units' => 1]);
    $organization = Organization::factory()->create(['plan_id' => $plan->id]);
    $condominium = Condominium::factory()->create(['organization_id' => $organization->id]);
    $admin = User::factory()->create();
    $this->tenant->run($condominium->id, fn () => app(AddMember::class)->handle($condominium, $admin, CondominiumRole::Admin));
    unitsIn($condominium, 1);

    $page = fn () => $this->actingAs($admin)->get('/condominio/viviendas');

    $page()->assertInertia(fn (Assert $p) => $p->where('plan_notice', null));

    $this->actingAs($admin)
        ->post('/condominio/viviendas', ['code' => 'B-2', 'type' => 'dwelling', 'is_active' => '1'])
        ->assertRedirect();

    $page()->assertInertia(fn (Assert $p) => $p
        ->where('plan_notice.plan', 'Hasta 1')
        ->where('plan_notice.units', 2)
        ->where('plan_notice.max_units', 1));
});
