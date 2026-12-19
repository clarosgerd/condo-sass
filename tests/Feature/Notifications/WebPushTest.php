<?php

declare(strict_types=1);

use App\Enums\DevicePlatform;
use App\Http\Controllers\Settings\WebDeviceController;
use App\Models\DeviceToken;
use App\Models\User;
use App\Modules\Billing\Notifications\PaymentRequestSubmitted;
use App\Notifications\Push\FcmSender;
use App\Notifications\Push\PushMessage;
use App\Notifications\Push\PushResult;
use App\Notifications\Push\WebPush;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;

/*
 * Push web: avisos en el navegador, con la sesión web en vez de un token de la app.
 */

beforeEach(function () {
    $this->credentials = ['project_id' => 'condo-prueba', 'client_email' => 'push@condo-prueba.test', 'private_key' => 'sin-uso', 'token_uri' => 'https://oauth2.googleapis.com/token'];
    $this->file = tempnam(sys_get_temp_dir(), 'fcm');
    file_put_contents($this->file, json_encode($this->credentials));
    config(['services.fcm' => ['credentials' => $this->file, 'web' => [
        'api_key' => 'clave-publica', 'app_id' => '1:2:web:3', 'sender_id' => 854, 'vapid_key' => 'vapid',
    ]]]);
    $this->user = User::factory()->create();
});

afterEach(fn () => @unlink($this->file));

it('la pantalla y el registro reciben los datos públicos, nunca la clave del servidor', function () {
    $expected = ['apiKey' => 'clave-publica', 'appId' => '1:2:web:3', 'messagingSenderId' => '854', 'projectId' => 'condo-prueba', 'vapidKey' => 'vapid'];
    $this->actingAs($this->user);

    $this->get('/settings/notifications')->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('web_push', $expected)->where('push_enabled', true));
    $this->getJson('/settings/notifications/device')->assertOk()->assertExactJson(['config' => $expected]);
});

it('sin toda la configuración no se ofrece', function () {
    config(['services.fcm.web.vapid_key' => null]);
    expect(WebPush::config())->toBeNull();

    config(['services.fcm.web.vapid_key' => 'vapid', 'services.fcm.credentials' => '']);
    expect(WebPush::config())->toBeNull();
});

it('registra el navegador, lo renueva sin duplicarlo y lo retira', function () {
    $this->actingAs($this->user);
    $this->postJson('/settings/notifications/device', ['token' => 'web-1'])->assertNoContent();
    $this->postJson('/settings/notifications/device', ['token' => 'web-1'])->assertNoContent();

    $device = DeviceToken::query()->sole();
    expect($device->user_id)->toBe($this->user->id)
        ->and($device->platform)->toBe(DevicePlatform::Web)
        ->and($device->personal_access_token_id)->toBeNull();

    // Firebase cambió el token: queda solo el nuevo.
    $this->postJson('/settings/notifications/device', ['token' => 'web-2'])->assertNoContent();
    expect(DeviceToken::query()->pluck('token')->all())->toBe(['web-2']);

    $this->deleteJson('/settings/notifications/device')->assertNoContent();
    expect(DeviceToken::query()->count())->toBe(0);
});

it('cada navegador es un dispositivo y solo se retira el propio', function () {
    $other = DeviceToken::query()->create(['user_id' => $this->user->id, 'platform' => DevicePlatform::Web, 'token' => 'compu', 'last_seen_at' => now()]);
    $this->actingAs($this->user)->postJson('/settings/notifications/device', ['token' => 'celular'])->assertNoContent();
    $this->deleteJson('/settings/notifications/device')->assertNoContent();

    expect(DeviceToken::query()->pluck('id')->all())->toBe([$other->id]);

    // Sin un dispositivo en esta sesión no borra nada.
    $this->deleteJson('/settings/notifications/device')->assertNoContent();
    expect(DeviceToken::query()->count())->toBe(1);
});

it('un navegador que cambió de persona pasa a la última que lo activó', function () {
    DeviceToken::query()->create(['user_id' => User::factory()->create()->id, 'platform' => DevicePlatform::Web, 'token' => 'compartida', 'last_seen_at' => now()]);
    $this->actingAs($this->user)->postJson('/settings/notifications/device', ['token' => 'compartida'])->assertNoContent();

    expect(DeviceToken::query()->sole()->user_id)->toBe($this->user->id);
});

it('al cerrar sesión ese navegador deja de recibir avisos', function () {
    $this->actingAs($this->user)->postJson('/settings/notifications/device', ['token' => 'web-1'])->assertNoContent();
    DeviceToken::query()->create(['user_id' => $this->user->id, 'platform' => DevicePlatform::Web, 'token' => 'otra', 'last_seen_at' => now()]);
    $this->post('/logout')->assertRedirect();

    $this->assertGuest();
    expect(DeviceToken::query()->pluck('token')->all())->toBe(['otra']);
});

it('pide sesión y un token válido', function () {
    $this->postJson('/settings/notifications/device', ['token' => 'x'])->assertUnauthorized();
    $this->getJson('/settings/notifications/device')->assertUnauthorized();

    $this->actingAs($this->user)->postJson('/settings/notifications/device', ['token' => str_repeat('a', 513)])->assertJsonValidationErrorFor('token');
    expect(session()->has(WebDeviceController::SESSION_KEY))->toBeFalse();
});

it('manda la página a abrir, y sin datos no manda una lista vacía', function () {
    Cache::put('fcm.access-token.'.md5($this->credentials['client_email']), 'acceso', now()->addMinutes(50));
    Http::fake(['*/messages:send' => Http::response(['name' => 'x'])]);
    $sender = new FcmSender($this->credentials);

    expect($sender->send('a', new PushMessage('Visita', 'Entró', 'app://visits', 'visitas', 'https://condo.test/condominio/mis-visitas')))->toBe(PushResult::Sent);
    $sender->send('b', new PushMessage('Hola', 'Aviso'));

    Http::assertSent(fn (HttpRequest $request) => $request['message']['token'] === 'a'
        && $request['message']['data'] === ['link' => 'app://visits', 'url' => 'https://condo.test/condominio/mis-visitas', 'tag' => 'visitas']);
    Http::assertSent(fn (HttpRequest $request) => $request['message']['token'] === 'b' && ! array_key_exists('data', $request['message']));
});

it('un aviso encolado antes de este cambio, sin la dirección web, se sigue mandando', function () {
    $message = PushMessage::fromArray(['title' => 'Hola', 'body' => 'Aviso', 'link' => null, 'collapse_key' => null]);

    expect($message->url)->toBeNull();
});

it('el aviso de un pago para revisar abre la solicitud', function () {
    $reflection = new ReflectionClass(PaymentRequestSubmitted::class);
    $arguments = array_map(fn (ReflectionParameter $parameter) => $parameter->getName() === 'url' ? 'https://condo.test/solicitud' : 'dato', $reflection->getConstructor()->getParameters());

    expect($reflection->newInstanceArgs($arguments)->toPush($this->user)->url)->toBe('https://condo.test/solicitud');
});
