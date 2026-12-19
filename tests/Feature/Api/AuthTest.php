<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Actions\SuspendOrganization;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;

/*
 * D3: sesión de la API v1 con un token por dispositivo.
 */

beforeEach(function () {
    $this->user = User::factory()->create(['email' => 'ana@ejemplo.bo', 'password' => 'secreta-123', 'name' => 'Ana Pérez']);
});

function apiLogin(array $overrides = []): TestResponse
{
    return test()->postJson('/api/v1/auth/login', ['email' => 'ana@ejemplo.bo', 'password' => 'secreta-123', 'device_name' => 'iPhone de Ana', ...$overrides]);
}

it('inicia sesión y devuelve un token del dispositivo que vence', function () {
    $response = apiLogin(['email' => 'ANA@ejemplo.bo'])
        ->assertCreated()
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.user.email', 'ana@ejemplo.bo')
        ->assertJsonPath('data.user.email_verified', true)
        ->assertHeader('X-Request-Id');

    $token = PersonalAccessToken::findToken($response->json('data.token'));

    expect($token?->name)->toBe('iPhone de Ana')
        ->and($token?->tokenable?->is($this->user))->toBeTrue()
        ->and($token?->expires_at?->isSameDay(now()->addDays(90)))->toBeTrue()
        ->and($response->json('data.expires_at'))->toBe($token?->expires_at?->toIso8601ZuluString());

    $this->withToken($response->json('data.token'))->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.name', 'Ana Pérez');
});

it('un token por dispositivo: volver a entrar en el mismo reemplaza el anterior', function () {
    $first = apiLogin()->json('data.token');
    apiLogin()->assertCreated();
    apiLogin(['device_name' => 'Tablet'])->assertCreated();

    expect($this->user->tokens()->pluck('name')->sort()->values()->all())->toBe(['Tablet', 'iPhone de Ana'])
        ->and(PersonalAccessToken::findToken($first))->toBeNull();
});

it('rechaza credenciales malas con el formato de error de la API', function () {
    apiLogin(['password' => 'otra'])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonPath('error.message', 'Los datos enviados no son válidos.')
        ->assertJsonPath('error.fields.email.0', __('auth.failed'))
        ->assertJsonStructure(['error' => ['code', 'message', 'fields', 'request_id']]);

    apiLogin(['device_name' => ''])->assertJsonPath('error.fields.device_name.0', 'El campo nombre del dispositivo es obligatorio.');
});

it('no entra con el correo sin verificar ni con verificación en dos pasos', function () {
    $this->user->forceFill(['email_verified_at' => null])->save();
    apiLogin()->assertForbidden()->assertJsonPath('error.code', 'email_unverified');

    $this->user->forceFill(['email_verified_at' => now(), 'two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
    apiLogin()->assertForbidden()->assertJsonPath('error.code', 'two_factor_required');

    expect($this->user->tokens()->count())->toBe(0);
});

it('limita los intentos de login por cuenta', function () {
    RateLimiter::clear('api-login');

    foreach (range(1, 5) as $attempt) {
        apiLogin(['password' => 'mal'])->assertUnprocessable();
    }

    apiLogin()->assertTooManyRequests()
        ->assertJsonPath('error.code', 'rate_limited')
        ->assertHeader('Retry-After');

    // Otra cuenta desde la misma IP todavía puede.
    User::factory()->create(['email' => 'luis@ejemplo.bo', 'password' => 'secreta-123']);
    apiLogin(['email' => 'luis@ejemplo.bo'])->assertCreated();
});

it('cierra la sesión de este dispositivo o de todos', function () {
    $phone = apiLogin()->json('data.token');
    $tablet = apiLogin(['device_name' => 'Tablet'])->json('data.token');

    $this->withToken($phone)->postJson('/api/v1/auth/logout')->assertNoContent();
    expect(PersonalAccessToken::findToken($phone))->toBeNull()
        ->and(PersonalAccessToken::findToken($tablet))->not->toBeNull();

    $this->app['auth']->forgetGuards();
    $this->withToken($phone)->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');

    $this->app['auth']->forgetGuards();
    $this->withToken($tablet)->postJson('/api/v1/auth/logout-all')->assertNoContent();
    expect($this->user->tokens()->count())->toBe(0);
});

it('un token vencido no sirve', function () {
    $token = apiLogin()->json('data.token');
    $this->travel(91)->days();

    $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
});

it('me devuelve los condominios a los que puede entrar, con roles y viviendas', function () {
    $tenant = app(TenantContext::class);
    [$a, $b, $suspended] = Condominium::factory()->count(3)->create();
    $a->update(['name' => 'Torres del Sur', 'unit_label' => 'departamento']);

    app(AddMember::class)->handle($a, $this->user, CondominiumRole::Board);
    $tenant->run($a->id, function () {
        $unit = Unit::factory()->create(['code' => 'A-101']);
        app(AddResident::class)->handle($unit, ['name' => 'Ana', 'email' => 'ana@ejemplo.bo', 'relation' => 'owner', 'is_primary' => true]);
    });
    app(AddMember::class)->handle($b, $this->user, CondominiumRole::Guard);
    app(AddMember::class)->handle($suspended, $this->user, CondominiumRole::Admin);
    app(SuspendOrganization::class)->handle($suspended->organization);

    $token = apiLogin()->json('data.token');

    $this->withToken($token)->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonCount(2, 'data.memberships')
        ->assertJsonPath('data.memberships.0.condominium.name', 'Torres del Sur')
        ->assertJsonPath('data.memberships.0.condominium.timezone', 'America/La_Paz')
        ->assertJsonPath('data.memberships.0.condominium.unit_label', 'departamento')
        ->assertJsonPath('data.memberships.0.roles', [['value' => 'board', 'label' => 'Directorio'], ['value' => 'owner', 'label' => 'Propietario']])
        ->assertJsonPath('data.memberships.0.units.0.code', 'A-101')
        ->assertJsonPath('data.memberships.0.units.0.relation', 'owner')
        ->assertJsonPath('data.memberships.0.units.0.is_primary', true)
        ->assertJsonPath('data.memberships.1.roles.0.value', 'guard')
        ->assertJsonPath('data.memberships.1.units', []);
});

it('sin token responde 401 y una ruta desconocida 404, con el formato de la API', function () {
    $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
    $this->getJson('/api/v1/no-existe')->assertNotFound()->assertJsonPath('error.code', 'not_found');

    // Aun pidiendo HTML, /api responde JSON.
    $this->get('/api/v1/me', ['Accept' => 'text/html'])->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
});

it('respeta el X-Request-Id del cliente', function () {
    $this->getJson('/api/v1/me', ['X-Request-Id' => 'app-1234abcd'])
        ->assertHeader('X-Request-Id', 'app-1234abcd')
        ->assertJsonPath('error.request_id', 'app-1234abcd');
});

it('cerrar sesión por la API con la sesión web no rompe', function () {
    $this->actingAs($this->user)
        ->withHeader('Referer', config('app.url'))
        ->postJson('/api/v1/auth/logout')
        ->assertNoContent();
});
