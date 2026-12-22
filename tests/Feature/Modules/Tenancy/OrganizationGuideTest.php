<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\ActivateOrganization;
use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\OrganizationManager;
use App\Modules\Tenancy\Notifications\SubscriptionNotice;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * X5: primeros pasos de la administradora nueva y sus condominios propios.
 */

beforeEach(function () {
    $this->organization = Organization::factory()->create(['name' => 'Gestora Illimani']);
    $this->manager = User::factory()->create();
    OrganizationManager::query()->create(['organization_id' => $this->organization->id, 'user_id' => $this->manager->id]);
    $this->data = ['name' => 'Torres del Illimani', 'country' => 'BO', 'currency' => 'BOB', 'timezone' => 'America/La_Paz', 'unit_label' => 'departamento', 'address' => ''];
});

it('muestra los primeros pasos a quien responde por la administradora', function () {
    $this->actingAs($this->manager)->get('/mi-administradora/primeros-pasos')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('organization/guide')
        ->where('organization.id', $this->organization->id)
        ->where('can_create', true)
        ->has('condominiums', 0));

    $this->actingAs(User::factory()->create())->get("/mi-administradora/{$this->organization->id}/primeros-pasos")->assertForbidden();
    $this->actingAs(User::factory()->create())->get('/mi-administradora/primeros-pasos')->assertForbidden();
});

it('crea su condominio, queda como administrador y entra a él', function () {
    $this->actingAs($this->manager)->get("/mi-administradora/{$this->organization->id}/condominios/crear")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('organization/condominiums/create'));

    $this->actingAs($this->manager)->post("/mi-administradora/{$this->organization->id}/condominios", $this->data)
        ->assertRedirect("/mi-administradora/{$this->organization->id}/primeros-pasos");

    $condominium = Condominium::query()->where('organization_id', $this->organization->id)->sole();
    expect($condominium->name)->toBe('Torres del Illimani')
        ->and(Membership::query()->withoutGlobalScopes()->where('condominium_id', $condominium->id)->where('user_id', $this->manager->id)->exists())->toBeTrue()
        ->and(session(ResolveCondominium::SESSION_KEY))->toBe($condominium->id);

    $this->actingAs($this->manager)->get("/mi-administradora/{$this->organization->id}/primeros-pasos")->assertInertia(fn (Assert $page) => $page
        ->where('condominiums.0.name', 'Torres del Illimani')
        ->where('condominiums.0.units', 0)
        ->where('condominiums.0.members', 1));
    // Como administrador del condominio, ya puede importar las viviendas e invitar.
    $this->actingAs($this->manager)->get('/condominio/viviendas/importar')->assertOk();
    $this->actingAs($this->manager)->get('/condominio/invitaciones')->assertOk();
});

it('no crea condominios hasta el alta, ni en una administradora ajena', function () {
    $pending = Organization::factory()->create(['status' => OrganizationStatus::Pending]);
    OrganizationManager::query()->create(['organization_id' => $pending->id, 'user_id' => $this->manager->id]);

    $this->actingAs($this->manager)->get("/mi-administradora/{$pending->id}/condominios/crear")->assertForbidden();
    $this->actingAs($this->manager)->post("/mi-administradora/{$pending->id}/condominios", $this->data)->assertForbidden();
    $this->actingAs($this->manager)->get("/mi-administradora/{$pending->id}/primeros-pasos")->assertInertia(fn (Assert $page) => $page->where('can_create', false));

    $other = Organization::factory()->create();
    $this->actingAs($this->manager)->post("/mi-administradora/{$other->id}/condominios", $this->data)->assertForbidden();
    $this->actingAs(User::factory()->superadmin()->create())->post("/mi-administradora/{$this->organization->id}/condominios", $this->data)->assertForbidden();
    expect(Condominium::query()->count())->toBe(0);
});

it('el correo de alta lleva a los primeros pasos', function () {
    Notification::fake();
    $pending = Organization::factory()->create(['status' => OrganizationStatus::Pending]);
    OrganizationManager::query()->create(['organization_id' => $pending->id, 'user_id' => $this->manager->id]);

    app(ActivateOrganization::class)->handle($pending);

    Notification::assertSentTo($this->manager, SubscriptionNotice::class, fn (SubscriptionNotice $notice) => $notice->url === route('organization.guide', $pending->id));
});
