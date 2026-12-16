<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\SuspendOrganization;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    // Ruta de prueba, solo existe durante este test. Usa el alias del middleware.
    Route::middleware(['web', 'auth', 'condominium'])
        ->get('/_tenant-probe', fn () => response()->json([
            'condominium_id' => app(TenantContext::class)->id(),
        ]));

    app(TenantContext::class)->forget();

    $this->user = User::factory()->create();
    $this->a = Condominium::factory()->create();
    $this->b = Condominium::factory()->create();

    Membership::query()->create(['user_id' => $this->user->id, 'condominium_id' => $this->a->id]);
});

it('usa la primera membresía activa si la sesión no tiene condominio', function () {
    $this->actingAs($this->user)
        ->getJson('/_tenant-probe')
        ->assertOk()
        ->assertJson(['condominium_id' => $this->a->id])
        ->assertSessionHas(ResolveCondominium::SESSION_KEY, $this->a->id);
});

it('usa el condominio de la sesión si el usuario es miembro', function () {
    Membership::query()->create(['user_id' => $this->user->id, 'condominium_id' => $this->b->id]);

    $this->actingAs($this->user)
        ->withSession([ResolveCondominium::SESSION_KEY => $this->b->id])
        ->getJson('/_tenant-probe')
        ->assertOk()
        ->assertJson(['condominium_id' => $this->b->id]);
});

it('si la sesión apunta a un condominio ajeno, pasa a uno propio y nunca entra al ajeno', function () {
    $this->actingAs($this->user)
        ->withSession([ResolveCondominium::SESSION_KEY => $this->b->id])
        ->getJson('/_tenant-probe')
        ->assertOk()
        ->assertJson(['condominium_id' => $this->a->id])
        ->assertSessionHas(ResolveCondominium::SESSION_KEY, $this->a->id);
});

it('si lo sacan del condominio de la sesión, pasa al siguiente que tenga', function () {
    Membership::query()->create(['user_id' => $this->user->id, 'condominium_id' => $this->b->id]);
    Membership::query()->where('user_id', $this->user->id)->where('condominium_id', $this->b->id)
        ->update(['status' => Membership::STATUS_INACTIVE]);

    $this->actingAs($this->user)
        ->withSession([ResolveCondominium::SESSION_KEY => $this->b->id])
        ->getJson('/_tenant-probe')
        ->assertOk()
        ->assertJson(['condominium_id' => $this->a->id]);
});

it('si suspenden la administradora del condominio de la sesión, pasa a otro que tenga', function () {
    Membership::query()->create(['user_id' => $this->user->id, 'condominium_id' => $this->b->id]);
    app(SuspendOrganization::class)->handle($this->b->organization);

    $this->actingAs($this->user)
        ->withSession([ResolveCondominium::SESSION_KEY => $this->b->id])
        ->getJson('/_tenant-probe')
        ->assertOk()
        ->assertJson(['condominium_id' => $this->a->id]);
});

it('rechaza a un usuario sin membresías', function () {
    $stranger = User::factory()->create();

    $this->actingAs($stranger)
        ->getJson('/_tenant-probe')
        ->assertForbidden();
});

it('rechaza una membresía inactiva si no tiene otra', function () {
    Membership::query()->where('user_id', $this->user->id)->update(['status' => Membership::STATUS_INACTIVE]);

    $this->actingAs($this->user)
        ->getJson('/_tenant-probe')
        ->assertForbidden();
});

it('rechaza el acceso si la administradora está suspendida y no tiene otro condominio', function () {
    $suspended = Organization::factory()->suspended()->create();
    $condominium = Condominium::factory()->create(['organization_id' => $suspended->id]);
    $user = User::factory()->create();
    Membership::query()->create(['user_id' => $user->id, 'condominium_id' => $condominium->id]);

    $this->actingAs($user)
        ->getJson('/_tenant-probe')
        ->assertForbidden();
});

it('exige iniciar sesión', function () {
    $this->getJson('/_tenant-probe')->assertUnauthorized();
});

it('limpia el condominio activo al terminar la petición', function () {
    $this->actingAs($this->user)->getJson('/_tenant-probe')->assertOk();

    expect(app(TenantContext::class)->has())->toBeFalse();
});
