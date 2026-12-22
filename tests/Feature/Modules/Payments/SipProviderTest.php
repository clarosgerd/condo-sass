<?php

declare(strict_types=1);

use App\Modules\Payments\Actions\CreateIntent;
use App\Modules\Payments\Actions\FindPaymentAccount;
use App\Modules\Payments\Actions\SavePaymentAccount;
use App\Modules\Payments\Enums\IntentStatus;
use App\Modules\Payments\Enums\ProviderKey;
use App\Modules\Payments\Enums\RemoteState;
use App\Modules\Payments\Exceptions\ProviderUnavailable;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Providers\SipProvider;
use App\Modules\Payments\Support\Providers;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/*
 * Y1: el servicio SIP de MC4, con respuestas grabadas (tests/Fixtures/sip). No sale nada a la red.
 */

const SIP_AUTH = 'https://sip.test/autenticacion/';
const SIP_API = 'https://sip.test/api/';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-18 20:00', 'America/La_Paz')->utc());
    config(['payments.sip.auth_url' => SIP_AUTH, 'payments.sip.api_url' => SIP_API]);
    Http::preventStrayRequests();
    $this->condominium = Condominium::factory()->create();
    $this->in = fn (Closure $callback) => app(TenantContext::class)->run($this->condominium->id, $callback);
    $this->credentials = [
        'username' => 'usuario-sip', 'password' => 'clave-secreta-sip', 'apikey' => 'apikey-secreta', 'apikey_service' => 'apikey-servicio-secreta',
        'notice_user' => 'aviso', 'notice_password' => 'clave-del-aviso',
    ];
    $this->account = ($this->in)(fn () => app(SavePaymentAccount::class)->handle(ProviderKey::Sip, $this->credentials));
    // Un JWT con su vencimiento; la firma no se verifica.
    $this->jwt = fn (int $expires, string $id = 'a') => implode('.', [
        rtrim(strtr(base64_encode('{"alg":"HS256"}'), '+/', '-_'), '='),
        rtrim(strtr(base64_encode(json_encode(['sub' => $id, 'exp' => $expires])), '+/', '-_'), '='),
        'firma',
    ]);
    $this->fixture = fn (string $name, array $replace = []) => json_decode(strtr((string) file_get_contents(base_path("tests/Fixtures/sip/{$name}.json")), $replace), true);
    $this->token = fn (string $jwt) => Http::response(($this->fixture)('token', ['__TOKEN__' => $jwt]));
    $this->intent = fn (): PaymentIntent => ($this->in)(fn () => app(CreateIntent::class)->handle([
        'purpose' => 'prueba', 'subject' => ['id' => 7], 'description' => 'Expensas de diciembre de 2026 de A-101',
        'amount' => 35_000, 'expires_at' => CarbonImmutable::parse('2026-12-19 18:00', 'America/La_Paz')->utc(),
    ]));
});

it('genera el QR con el monto, la glosa y el vencimiento por día', function () {
    $jwt = ($this->jwt)(now()->addHour()->getTimestamp());
    Http::fake([SIP_AUTH.'generarToken' => ($this->token)($jwt), SIP_API.'generaQr' => Http::response(($this->fixture)('genera-qr'))]);

    $intent = ($this->intent)();

    expect($intent->provider_id)->toBe('75631954')
        ->and($intent->qr_image)->toStartWith('data:image/png;base64,iVBOR');
    Http::assertSent(fn (Request $request) => $request->url() === SIP_AUTH.'generarToken'
        && $request->hasHeader('apikey', 'apikey-secreta')
        && $request->data() === ['username' => 'usuario-sip', 'password' => 'clave-secreta-sip']);
    Http::assertSent(fn (Request $request) => $request->url() === SIP_API.'generaQr'
        && $request->hasHeader('Authorization', 'Bearer '.$jwt)
        && $request->hasHeader('apikeyServicio', 'apikey-servicio-secreta')
        && $request['alias'] === $intent->reference
        && (float) $request['monto'] === 350.0
        && $request['moneda'] === 'BOB'
        && $request['detalleGlosa'] === 'Expensas de diciembre de 2026'
        && $request['fechaVencimiento'] === '19/12/2026'
        && $request['callback'] === route('payments.webhook', 'sip')
        && $request['unicoUso'] === 'true');
});

it('guarda el token hasta que vence y lo renueva si SIP lo rechaza', function () {
    $first = ($this->jwt)(now()->addMinutes(30)->getTimestamp(), 'primero');
    $second = ($this->jwt)(now()->addHours(2)->getTimestamp(), 'segundo');
    $third = ($this->jwt)(now()->addHours(2)->getTimestamp(), 'tercero');
    Http::fake([
        SIP_AUTH.'generarToken' => Http::sequence()
            ->push(($this->fixture)('token', ['__TOKEN__' => $first]))
            ->push(($this->fixture)('token', ['__TOKEN__' => $second]))
            ->push(($this->fixture)('token', ['__TOKEN__' => $third])),
        SIP_API.'generaQr' => Http::response(($this->fixture)('genera-qr')),
        SIP_API.'estadoTransaccion' => Http::sequence()
            ->push(($this->fixture)('estado-pendiente'))
            ->push(['codigo' => '401', 'mensaje' => 'Token vencido'], 401)
            ->push(($this->fixture)('estado-pendiente')),
    ]);
    $intent = ($this->intent)();
    $sip = app(SipProvider::class);
    $sent = fn (string $url) => collect(Http::recorded())->filter(fn (array $pair) => $pair[0]->url() === $url)->values();

    // Generar y consultar: un solo token.
    expect($sip->status($this->account, $intent)->state)->toBe(RemoteState::Pending)
        ->and($sent(SIP_AUTH.'generarToken'))->toHaveCount(1);

    // Vencido según su `exp`, pide otro antes de llamar; SIP lo rechaza igual y se renueva una vez.
    $this->travel(31)->minutes();
    expect($sip->status($this->account, $intent)->state)->toBe(RemoteState::Pending)
        ->and($sent(SIP_AUTH.'generarToken'))->toHaveCount(3)
        ->and($sent(SIP_API.'estadoTransaccion'))->toHaveCount(3)
        ->and($sent(SIP_API.'estadoTransaccion')[1][0]->header('Authorization'))->toBe(['Bearer '.$second])
        ->and($sent(SIP_API.'estadoTransaccion')[2][0]->header('Authorization'))->toBe(['Bearer '.$third]);
});

it('si el token nuevo también se rechaza, no insiste', function () {
    Http::fake([
        SIP_AUTH.'generarToken' => ($this->token)(($this->jwt)(now()->addHour()->getTimestamp())),
        SIP_API.'generaQr' => Http::response(['codigo' => '401', 'mensaje' => 'No autorizado'], 401),
    ]);

    expect(fn () => ($this->intent)())->toThrow(ProviderUnavailable::class);
    expect(collect(Http::recorded())->filter(fn ($pair) => $pair[0]->url() === SIP_API.'generaQr')->count())->toBe(2);
});

it('traduce el estado de SIP', function (string $state, RemoteState $expected, int $paid) {
    Http::fake([
        SIP_AUTH.'generarToken' => ($this->token)(($this->jwt)(now()->addHour()->getTimestamp())),
        SIP_API.'generaQr' => Http::response(($this->fixture)('genera-qr')),
    ]);
    $intent = ($this->intent)();
    $body = ($this->fixture)('estado-pagado', ['__ALIAS__' => $intent->reference]);
    $body['objeto']['estadoActual'] = $state;
    Http::fake([SIP_API.'estadoTransaccion' => Http::response($body)]);

    $status = app(SipProvider::class)->status($this->account, $intent);

    expect($status->state)->toBe($expected)->and($status->paidAmount)->toBe($paid);

    if ($expected === RemoteState::Paid) {
        // SIP da la hora de La Paz; se guarda el instante.
        expect($status->paidAt?->eq(CarbonImmutable::parse('2026-12-18 21:14:05', 'America/La_Paz')))->toBeTrue();
    }
})->with([
    'pagado' => ['PAGADO', RemoteState::Paid, 35_000],
    'pendiente' => ['PENDIENTE', RemoteState::Pending, 0],
    'expirado' => ['EXPIRADO', RemoteState::Expired, 0],
    'inhabilitado' => ['INHABILITADO', RemoteState::Cancelled, 0],
]);

it('un error de SIP no confirma nada y no deja credenciales en el mensaje ni en los logs', function () {
    Log::spy();
    Http::fake([SIP_AUTH.'generarToken' => Http::response(($this->fixture)('error'), 200)]);

    try {
        ($this->intent)();
        $this->fail('Tenía que fallar.');
    } catch (ProviderUnavailable $e) {
        expect($e->getMessage())->toContain('generarToken')->toContain('1001')
            ->not->toContain('clave-secreta-sip')->not->toContain('apikey-secreta')->not->toContain('Credenciales invalidas');
    }

    Log::shouldHaveReceived('warning')->withArgs(fn (string $channel, array $context) => $channel === 'payments.sip'
        && $context['codigo'] === '1001'
        && ! str_contains((string) json_encode($context), 'secreta'));
    // El cobro que no llegó a tener QR queda cancelado: nadie lo vio.
    expect(PaymentIntent::query()->withoutGlobalScopes()->sole()->status)->toBe(IntentStatus::Cancelled);
});

it('un estado ERROR o SIP caído no confirman nada', function () {
    $calls = 0;
    Http::fake([
        SIP_AUTH.'generarToken' => ($this->token)(($this->jwt)(now()->addHour()->getTimestamp())),
        SIP_API.'generaQr' => Http::response(($this->fixture)('genera-qr')),
        SIP_API.'estadoTransaccion' => function () use (&$calls) {
            if (++$calls === 1) {
                return Http::response(['codigo' => '0000', 'mensaje' => 'Consulta exitosa', 'objeto' => ['estadoActual' => 'ERROR']]);
            }

            throw new ConnectionException('timeout');
        },
    ]);
    $intent = ($this->intent)();

    expect(fn () => app(SipProvider::class)->status($this->account, $intent))->toThrow(ProviderUnavailable::class, 'estado sin resolver: ERROR')
        ->and(fn () => app(SipProvider::class)->status($this->account, $intent))->toThrow(ProviderUnavailable::class, 'SIP no responde.');
});

it('inhabilita el QR por su alias', function () {
    Http::fake([
        SIP_AUTH.'generarToken' => ($this->token)(($this->jwt)(now()->addHour()->getTimestamp())),
        SIP_API.'generaQr' => Http::response(($this->fixture)('genera-qr')),
        SIP_API.'inhabilitarPago' => Http::response(($this->fixture)('inhabilitar')),
    ]);
    $intent = ($this->intent)();

    app(SipProvider::class)->cancel($this->account, $intent);

    Http::assertSent(fn (Request $request) => $request->url() === SIP_API.'inhabilitarPago' && $request->data() === ['alias' => $intent->reference]);
});

it('el aviso de SIP con Basic Auth registra el pago después de consultarlo', function () {
    Http::fake([
        SIP_AUTH.'generarToken' => ($this->token)(($this->jwt)(now()->addHour()->getTimestamp())),
        SIP_API.'generaQr' => Http::response(($this->fixture)('genera-qr')),
    ]);
    $intent = ($this->intent)();
    Http::fake([SIP_API.'estadoTransaccion' => Http::response(($this->fixture)('estado-pagado', ['__ALIAS__' => $intent->reference]))]);
    $body = ['alias' => $intent->reference, 'idQr' => '75631954', 'monto' => 350.0, 'moneda' => 'BOB'];

    $this->withBasicAuth('aviso', 'otra-clave')->postJson('/webhooks/pagos/sip', $body)->assertUnauthorized();
    expect($intent->refresh()->status)->toBe(IntentStatus::Pending);

    $this->withBasicAuth('aviso', 'clave-del-aviso')->postJson('/webhooks/pagos/sip', $body)
        ->assertOk()->assertExactJson(['codigo' => '0000', 'mensaje' => 'Registro Exitoso']);

    expect($intent->refresh()->status)->toBe(IntentStatus::Paid)->and($intent->paid_amount)->toBe(35_000);
    expect((string) json_encode(DB::table('webhook_inbox')->get()))->not->toContain('clave-del-aviso');
});

it('sin las direcciones configuradas SIP no se usa', function () {
    config(['payments.sip.auth_url' => null]);

    expect(app(Providers::class)->allows(ProviderKey::Sip))->toBeFalse()
        ->and(($this->in)(fn () => app(FindPaymentAccount::class)->handle()))->toBeNull();
    $this->postJson('/webhooks/pagos/sip', ['alias' => 'CO-X'])->assertNotFound();
    Http::assertNothingSent();
});
