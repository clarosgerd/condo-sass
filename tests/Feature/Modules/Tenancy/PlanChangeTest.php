<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\GenerateSubscriptionCharges;
use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\OrganizationManager;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\SubscriptionCharge;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Notifications\SubscriptionNotice;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * X6: la administradora cambia de plan y rige desde el mes siguiente.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-18 21:00', 'America/La_Paz')->utc());
    Notification::fake();
    $this->superadmin = User::factory()->superadmin()->create();
    $this->small = Plan::factory()->create(['name' => 'Hasta 2', 'max_units' => 2, 'monthly_price' => 20_000]);
    $this->medium = Plan::factory()->create(['name' => 'Hasta 50', 'max_units' => 50, 'monthly_price' => 45_000]);
    $this->large = Plan::factory()->create(['name' => 'Hasta 150', 'max_units' => 150, 'monthly_price' => 60_000]);
    $this->organization = Organization::factory()->create(['name' => 'Gestora Illimani', 'plan_id' => $this->medium->id]);
    $this->manager = User::factory()->create();
    OrganizationManager::query()->create(['organization_id' => $this->organization->id, 'user_id' => $this->manager->id]);
    $this->change = fn (int $planId) => $this->actingAs($this->manager)->post("/mi-administradora/{$this->organization->id}/cambio-de-plan", ['plan_id' => $planId]);
});

it('pide otro plan, que rige desde el mes siguiente', function () {
    $this->actingAs($this->manager)->get("/mi-administradora/{$this->organization->id}")->assertInertia(fn (Assert $page) => $page
        ->where('plan_change.from', '2027-01-01')
        ->where('plan_change.next', null)
        ->has('plan_change.plans', 3)
        ->where('plan_change.plans.1.current', true));

    ($this->change)($this->large->id)->assertRedirect()->assertSessionHasNoErrors();

    $this->organization->refresh();
    expect($this->organization->plan_id)->toBe($this->medium->id)
        ->and($this->organization->next_plan_id)->toBe($this->large->id)
        ->and($this->organization->next_plan_from?->toDateString())->toBe('2027-01-01');
    Notification::assertSentTo($this->superadmin, SubscriptionNotice::class, fn (SubscriptionNotice $notice) => str_contains($notice->subject, 'Gestora Illimani cambia de plan')
        && $notice->lines === ['De Hasta 50 a Hasta 150 desde el 01/01/2027.']);

    $this->actingAs($this->manager)->get("/mi-administradora/{$this->organization->id}")->assertInertia(fn (Assert $page) => $page
        ->where('plan_change.next.name', 'Hasta 150')->where('plan_change.next.from', '2027-01-01'));
    $this->actingAs($this->superadmin)->get("/plataforma/organizaciones/{$this->organization->id}/editar")->assertInertia(fn (Assert $page) => $page
        ->where('next_plan.name', 'Hasta 150'));

    // Se puede cancelar antes de que rija.
    $this->actingAs($this->manager)->delete("/mi-administradora/{$this->organization->id}/cambio-de-plan")->assertRedirect();
    expect($this->organization->refresh()->next_plan_id)->toBeNull();
    $this->actingAs($this->manager)->delete("/mi-administradora/{$this->organization->id}/cambio-de-plan")->assertSessionHasErrors('plan_id');
});

it('no cambia a su mismo plan, a uno fuera de venta ni a uno más chico que sus viviendas', function () {
    $condominium = Condominium::factory()->create(['organization_id' => $this->organization->id]);
    app(TenantContext::class)->run($condominium->id, fn () => Unit::factory()->count(3)->create());
    $old = Plan::factory()->create(['monthly_price' => 10_000, 'is_active' => false]);

    ($this->change)($this->medium->id)->assertSessionHasErrors(['plan_id' => 'Ya tenés ese plan.']);
    ($this->change)($old->id)->assertSessionHasErrors('plan_id');
    ($this->change)($this->small->id)->assertSessionHasErrors(['plan_id' => 'Tenés 3 viviendas y ese plan llega hasta 2.']);
    expect($this->organization->refresh()->next_plan_id)->toBeNull();
});

it('solo lo pide quien responde por una administradora activa', function () {
    $this->actingAs(User::factory()->create())->post("/mi-administradora/{$this->organization->id}/cambio-de-plan", ['plan_id' => $this->large->id])->assertForbidden();

    $this->organization->forceFill(['status' => OrganizationStatus::Suspended])->save();
    ($this->change)($this->large->id)->assertSessionHasErrors('plan_id');
    $this->actingAs($this->manager)->get("/mi-administradora/{$this->organization->id}")->assertInertia(fn (Assert $page) => $page->has('plan_change.plans', 0));
});

it('rige el 1.º del mes y el cobro de ese mes sale con el plan nuevo', function () {
    ($this->change)($this->large->id)->assertSessionHasNoErrors();

    $this->travelTo(CarbonImmutable::parse('2026-12-31 23:00', 'America/La_Paz')->utc());
    $this->artisan('plataforma:aplicar-cambios-de-plan')->expectsOutputToContain('Ningún cambio')->assertSuccessful();
    expect($this->organization->refresh()->plan_id)->toBe($this->medium->id);

    // El superadmin genera enero antes de que corra el comando: ya sale con el plan nuevo.
    app(GenerateSubscriptionCharges::class)->handle(CarbonImmutable::parse('2027-01-01'));
    expect(SubscriptionCharge::query()->where('organization_id', $this->organization->id)->whereDate('period', '2027-01-01')->value('amount'))->toBe(60_000)
        ->and($this->organization->refresh()->plan_id)->toBe($this->large->id)
        ->and($this->organization->next_plan_id)->toBeNull();
});

it('el comando aplica el cambio el día que rige', function () {
    ($this->change)($this->large->id)->assertSessionHasNoErrors();

    $this->travelTo(CarbonImmutable::parse('2027-01-01 00:10', 'America/La_Paz')->utc());
    $this->artisan('plataforma:aplicar-cambios-de-plan')->expectsOutputToContain('Gestora Illimani')->assertSuccessful();

    expect($this->organization->refresh()->plan_id)->toBe($this->large->id)->and($this->organization->next_plan_from)->toBeNull();
});

it('si el superadmin cambia el plan en la ficha, rige ya y reemplaza el pedido', function () {
    ($this->change)($this->large->id)->assertSessionHasNoErrors();

    $this->actingAs($this->superadmin)->put("/plataforma/organizaciones/{$this->organization->id}", [
        'name' => 'Gestora Illimani', 'country' => 'BO', 'plan_id' => $this->small->id, 'contact_email' => '',
    ])->assertSessionHasNoErrors();

    $this->organization->refresh();
    expect($this->organization->plan_id)->toBe($this->small->id)->and($this->organization->next_plan_id)->toBeNull();

    // Un plan pedido no se puede borrar.
    ($this->change)($this->large->id)->assertSessionHasNoErrors();
    $this->actingAs($this->superadmin)->delete("/plataforma/planes/{$this->large->id}")->assertForbidden();
});
