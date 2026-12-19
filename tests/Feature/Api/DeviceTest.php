<?php

declare(strict_types=1);

use App\Enums\DevicePlatform;
use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\PersonalAccessToken;

/*
 * D5: tokens push por dispositivo, atados a la sesión de Sanctum.
 */

function deviceSession(User $user, string $device = 'iPhone'): string
{
    return $user->createToken($device, ['*'], now()->addDays(90))->plainTextToken;
}

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->session = deviceSession($this->user);
});

it('registra el token push del dispositivo de la sesión', function () {
    $response = $this->withToken($this->session)
        ->postJson('/api/v1/devices', ['platform' => 'android', 'token' => 'fcm-abc'])
        ->assertCreated()
        ->assertJsonPath('data.platform', 'android')
        ->assertJsonMissingPath('data.token')
        ->assertJsonStructure(['data' => ['id', 'platform', 'last_seen_at', 'created_at']]);

    $device = DeviceToken::query()->sole();

    expect($device->id)->toBe($response->json('data.id'))
        ->and($device->user_id)->toBe($this->user->id)
        ->and($device->platform)->toBe(DevicePlatform::Android)
        ->and($device->token)->toBe('fcm-abc')
        ->and($device->accessToken?->is(PersonalAccessToken::findToken($this->session)))->toBeTrue();
});

it('repetir el registro es idempotente y solo refresca la última vez', function () {
    $this->withToken($this->session)->postJson('/api/v1/devices', ['platform' => 'ios', 'token' => 'fcm-abc'])->assertCreated();
    $this->travel(2)->hours();

    $this->withToken($this->session)->postJson('/api/v1/devices', ['platform' => 'ios', 'token' => 'fcm-abc'])->assertOk();

    expect(DeviceToken::query()->count())->toBe(1)
        ->and(DeviceToken::query()->sole()->last_seen_at->isSameHour(now()))->toBeTrue();
});

it('si FCM rota el token, la sesión se queda solo con el nuevo', function () {
    $this->withToken($this->session)->postJson('/api/v1/devices', ['platform' => 'android', 'token' => 'viejo'])->assertCreated();
    $this->withToken($this->session)->postJson('/api/v1/devices', ['platform' => 'android', 'token' => 'nuevo'])->assertCreated();

    expect(DeviceToken::query()->pluck('token')->all())->toBe(['nuevo']);
});

it('un celular que cambia de cuenta pasa a quien entró último', function () {
    $this->withToken($this->session)->postJson('/api/v1/devices', ['platform' => 'android', 'token' => 'fcm-compartido'])->assertCreated();

    $other = User::factory()->create();
    $this->app['auth']->forgetGuards();
    $this->withToken(deviceSession($other))->postJson('/api/v1/devices', ['platform' => 'android', 'token' => 'fcm-compartido'])->assertOk();

    expect(DeviceToken::query()->sole()->user_id)->toBe($other->id)
        ->and($this->user->deviceTokens()->count())->toBe(0);
});

it('valida plataforma y token con el formato de error de la API', function () {
    $this->withToken($this->session)
        ->postJson('/api/v1/devices', ['platform' => 'windows', 'token' => ''])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonPath('error.fields.platform.0', 'El valor seleccionado para plataforma no es válido.')
        ->assertJsonPath('error.fields.token.0', 'El campo token de notificaciones es obligatorio.');

    $this->withToken($this->session)
        ->postJson('/api/v1/devices', ['platform' => 'web', 'token' => str_repeat('x', 513)])
        ->assertUnprocessable();

    expect(DeviceToken::query()->count())->toBe(0);
});

it('pide sesión de la app', function () {
    $this->postJson('/api/v1/devices', ['platform' => 'ios', 'token' => 'x'])->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
    $this->deleteJson('/api/v1/devices/1')->assertUnauthorized();
});

it('retira un token propio y responde 404 con uno ajeno', function () {
    $mine = $this->withToken($this->session)->postJson('/api/v1/devices', ['platform' => 'ios', 'token' => 'mio'])->json('data.id');

    $other = User::factory()->create();
    $this->app['auth']->forgetGuards();
    $otherSession = deviceSession($other);
    $theirs = $this->withToken($otherSession)->postJson('/api/v1/devices', ['platform' => 'ios', 'token' => 'ajeno'])->json('data.id');

    $this->withToken($otherSession)->deleteJson("/api/v1/devices/{$mine}")->assertNotFound()->assertJsonPath('error.code', 'not_found');

    $this->app['auth']->forgetGuards();
    $this->withToken($this->session)->deleteJson("/api/v1/devices/{$mine}")->assertNoContent();
    $this->withToken($this->session)->deleteJson("/api/v1/devices/{$mine}")->assertNotFound();

    expect(DeviceToken::query()->pluck('id')->all())->toBe([$theirs]);
});

it('cerrar sesión borra el token push de ese dispositivo', function () {
    $tablet = deviceSession($this->user, 'Tablet');
    $this->withToken($this->session)->postJson('/api/v1/devices', ['platform' => 'ios', 'token' => 'iphone'])->assertCreated();
    $this->app['auth']->forgetGuards();
    $this->withToken($tablet)->postJson('/api/v1/devices', ['platform' => 'android', 'token' => 'tablet'])->assertCreated();

    $this->app['auth']->forgetGuards();
    $this->withToken($this->session)->postJson('/api/v1/auth/logout')->assertNoContent();
    expect(DeviceToken::query()->pluck('token')->all())->toBe(['tablet']);

    $this->app['auth']->forgetGuards();
    $this->withToken($tablet)->postJson('/api/v1/auth/logout-all')->assertNoContent();
    expect(DeviceToken::query()->count())->toBe(0);
});

it('volver a entrar en el mismo dispositivo reemplaza la sesión y su token push', function () {
    $this->user->forceFill(['password' => 'secreta-123'])->save();
    $login = fn () => $this->postJson('/api/v1/auth/login', ['email' => $this->user->email, 'password' => 'secreta-123', 'device_name' => 'Moto G']);

    $this->withToken($login()->json('data.token'))->postJson('/api/v1/devices', ['platform' => 'android', 'token' => 'moto'])->assertCreated();
    $login()->assertCreated();

    expect(DeviceToken::query()->count())->toBe(0);
});

it('las sesiones vencidas se podan con sus tokens push', function () {
    $this->withToken($this->session)->postJson('/api/v1/devices', ['platform' => 'ios', 'token' => 'iphone'])->assertCreated();

    $this->travel(92)->days();
    Artisan::call('sanctum:prune-expired', ['--hours' => 24]);

    expect(DeviceToken::query()->count())->toBe(0)
        ->and(PersonalAccessToken::query()->count())->toBe(0);
});

it('no se registra con la sesión web', function () {
    $this->actingAs($this->user)
        ->withHeader('Referer', config('app.url'))
        ->postJson('/api/v1/devices', ['platform' => 'web', 'token' => 'x'])
        ->assertForbidden();
});

it('la poda de sesiones está programado', function () {
    $events = collect(app(Schedule::class)->events());

    expect($events->contains(fn ($event) => str_contains((string) $event->command, 'sanctum:prune-expired --hours=24')))->toBeTrue();
});
