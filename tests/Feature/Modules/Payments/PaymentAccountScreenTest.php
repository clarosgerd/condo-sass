<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Payments\Actions\EnableSimulator;
use App\Modules\Payments\Enums\ProviderKey;
use App\Modules\Payments\Models\PaymentAccount;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Y2: cargar las credenciales SIP del condominio y de la plataforma, y probar la conexión sin generar
 * cobros.
 */

beforeEach(function () {
    config(['payments.sip.auth_url' => 'https://sip.test/autenticacion/', 'payments.sip.api_url' => 'https://sip.test/api/', 'payments.simulator' => true]);
    Http::preventStrayRequests();
    $this->condominium = Condominium::factory()->create();
    $this->admin = User::factory()->create();
    $this->guard = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $this->admin, CondominiumRole::Admin);
    app(AddMember::class)->handle($this->condominium, $this->guard, CondominiumRole::Guard);
    $this->superadmin = User::factory()->superadmin()->create();
    $this->as = fn (User $user) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    $this->credentials = [
        'username' => ' usuario-sip ', 'password' => 'clave-secreta-sip', 'apikey' => 'apikey-secreta', 'apikey_service' => 'apikey-servicio-secreta',
        'notice_user' => 'aviso-condominio', 'notice_password' => 'clave-del-aviso',
    ];
    $this->tokenOk = fn () => Http::response(['codigo' => 'OK', 'mensaje' => 'ok', 'objeto' => ['token' => 'a.'.rtrim(base64_encode('{"exp":'.(time() + 3600).'}'), '=').'.b']]);
    $this->active = fn (bool $platform = false) => ($platform ? PaymentAccount::platform() : PaymentAccount::query()->withoutGlobalScopes()->where('condominium_id', $this->condominium->id))->where('is_active', true)->get();
});

it('conecta la cuenta del condominio después de probarla, sin generar cobros', function () {
    Http::fake(['https://sip.test/autenticacion/generarToken' => ($this->tokenOk)()]);

    ($this->as)($this->admin)->get('/condominio/cobro-qr')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('payments/account')->where('platform', false)->where('sip_available', true)->where('account', null)
        ->where('callback_url', route('payments.webhook', 'sip')));

    ($this->as)($this->admin)->put('/condominio/cobro-qr', $this->credentials)->assertRedirect()->assertSessionHasNoErrors();

    $account = ($this->active)()->sole();
    expect($account->provider)->toBe(ProviderKey::Sip)
        ->and($account->credentials['username'])->toBe('usuario-sip')
        ->and($account->credentials['notice_password'])->toBe('clave-del-aviso');
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), 'generarToken'));

    // La pantalla no devuelve ninguna clave.
    $page = ($this->as)($this->admin)->get('/condominio/cobro-qr');
    $page->assertInertia(fn (Assert $p) => $p->where('account.provider', 'sip')->where('account.notice_user', 'aviso-condominio'));
    expect($page->getContent())->not->toContain('clave-secreta-sip')->not->toContain('apikey-secreta')->not->toContain('clave-del-aviso');
});

it('si SIP rechaza las credenciales, no reemplaza la cuenta que había', function () {
    app(TenantContext::class)->run($this->condominium->id, fn () => app(EnableSimulator::class)->handle());
    Http::fake(['https://sip.test/autenticacion/generarToken' => Http::response(['codigo' => '1001', 'mensaje' => 'Credenciales invalidas'])]);

    ($this->as)($this->admin)->put('/condominio/cobro-qr', $this->credentials)->assertSessionHasErrors('username');

    expect(($this->active)()->sole()->provider)->toBe(ProviderKey::Simulated);
    ($this->as)($this->admin)->put('/condominio/cobro-qr', [...$this->credentials, 'apikey' => ''])->assertSessionHasErrors('apikey');
});

it('prueba la cuenta guardada y la desactiva', function () {
    Http::fake(['https://sip.test/autenticacion/generarToken' => Http::sequence()
        ->pushResponse(($this->tokenOk)())
        ->pushResponse(($this->tokenOk)())
        ->push(['codigo' => '1001', 'mensaje' => 'Credenciales invalidas'])]);
    ($this->as)($this->admin)->put('/condominio/cobro-qr', $this->credentials)->assertSessionHasNoErrors();

    ($this->as)($this->admin)->post('/condominio/cobro-qr/probar')->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Conexión correcta: SIP entregó un token.');
    ($this->as)($this->admin)->post('/condominio/cobro-qr/probar')->assertSessionHasErrors('test');

    ($this->as)($this->admin)->delete('/condominio/cobro-qr')->assertRedirect();
    expect(($this->active)())->toHaveCount(0);
    ($this->as)($this->admin)->post('/condominio/cobro-qr/probar')->assertSessionHasErrors('test');
});

it('la de la plataforma es solo del superadmin, y la del condominio de quien maneja la cobranza', function () {
    Http::fake(['https://sip.test/autenticacion/generarToken' => ($this->tokenOk)()]);

    ($this->as)($this->guard)->get('/condominio/cobro-qr')->assertForbidden();
    ($this->as)($this->guard)->put('/condominio/cobro-qr', $this->credentials)->assertForbidden();
    $this->actingAs($this->admin)->get('/plataforma/cobro-qr')->assertForbidden();

    $this->actingAs($this->superadmin)->get('/plataforma/cobro-qr')->assertOk()->assertInertia(fn (Assert $page) => $page->where('platform', true));
    $this->actingAs($this->superadmin)->put('/plataforma/cobro-qr', [...$this->credentials, 'notice_user' => 'aviso-plataforma'])->assertSessionHasNoErrors();

    expect(($this->active)(true)->sole()->credentials['notice_user'])->toBe('aviso-plataforma')
        ->and(($this->active)())->toHaveCount(0);
});

it('sin las direcciones de SIP no se puede conectar', function () {
    config(['payments.sip.api_url' => null]);

    ($this->as)($this->admin)->get('/condominio/cobro-qr')->assertInertia(fn (Assert $page) => $page->where('sip_available', false));
    ($this->as)($this->admin)->put('/condominio/cobro-qr', $this->credentials)->assertSessionHasErrors(['username' => 'SIP no está configurado en este servidor.']);
    Http::assertNothingSent();
});
