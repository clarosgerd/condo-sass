<?php

declare(strict_types=1);

use App\Enums\DevicePlatform;
use App\Enums\NotificationType;
use App\Jobs\SendPush;
use App\Models\DeviceToken;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\GenerateCharges;
use App\Modules\Billing\Actions\SaveAccountRate;
use App\Modules\Billing\Enums\RateMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Notifications\ChargesCreated;
use App\Modules\Billing\Notifications\LateFeeReminder;
use App\Modules\Billing\Notifications\PaymentRegistered;
use App\Modules\Billing\Notifications\PaymentRequestSubmitted;
use App\Modules\Exports\Models\Export;
use App\Modules\Exports\Notifications\ExportReady;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Notifications\Preferences;
use App\Notifications\Push\FcmSender;
use App\Notifications\Push\NullPushSender;
use App\Notifications\Push\PushChannel;
use App\Notifications\Push\PushMessage;
use App\Notifications\Push\PushResult;
use App\Notifications\Push\PushSender;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * J2 (PLT-01): avisos por correo y push (FCM) con preferencias por tipo y canal. Correo primero;
 * push solo cuando el servidor tiene credenciales de FCM y la persona registró un dispositivo.
 */

/** Un PushSender de prueba: guarda lo que manda y responde lo que se le pida por token. */
final class FakePushSender implements PushSender
{
    /** @var list<array{token: string, title: string}> */
    public array $sent = [];

    /** @param  array<string, PushResult>  $results */
    public function __construct(public array $results = []) {}

    public function enabled(): bool
    {
        return true;
    }

    public function send(string $token, PushMessage $message): PushResult
    {
        $this->sent[] = ['token' => $token, 'title' => $message->title];

        return $this->results[$token] ?? PushResult::Sent;
    }
}

function pushDevice(User $user, string $token): DeviceToken
{
    $session = $user->createToken('Teléfono', ['*'], now()->addDays(90));

    return DeviceToken::query()->create([
        'user_id' => $user->id, 'personal_access_token_id' => $session->accessToken->id,
        'platform' => DevicePlatform::Android, 'token' => $token, 'last_seen_at' => now(),
    ]);
}

function fcmCredentials(): array
{
    return ['project_id' => 'condo-prueba', 'client_email' => 'push@condo-prueba.iam.gserviceaccount.com', 'private_key' => 'sin-uso', 'token_uri' => 'https://oauth2.googleapis.com/token'];
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['name' => 'Torres del Sol', 'timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->a101, $this->a102] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101', 'aliquot' => '50']),
        Unit::factory()->create(['code' => 'A-102', 'aliquot' => '50']),
    ]);
    $this->expen = ($this->inCondo)(fn () => Account::query()->where('code', 'EXPEN')->sole());

    // Rosa es responsable de pago de las dos unidades.
    $this->rosa = User::factory()->create(['name' => 'Rosa Quispe', 'email' => 'rosa@demo.test']);
    foreach ([$this->a101, $this->a102] as $unit) {
        ($this->inCondo)(fn () => app(AddResident::class)->handle($unit, [
            'name' => 'Rosa Quispe', 'email' => 'rosa@demo.test', 'relation' => 'owner', 'is_primary' => true, 'is_billing_contact' => true,
        ]));
    }

    $this->member = function (CondominiumRole $role, string $name = 'Carmen Contadora') {
        $user = User::factory()->create(['name' => $name]);
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $user;
    };
    $this->login = fn (User $user) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
});

it('sin preferencias guardadas llega por correo; sin FCM no hay push', function () {
    $notification = new PaymentRegistered('Torres del Sol', 'A-101', 'Bs. 500,00', '15/12/2026', '000001', 'https://x');
    pushDevice($this->rosa, 'fcm-rosa');

    expect(app(PushSender::class))->toBeInstanceOf(NullPushSender::class)
        ->and($notification->via($this->rosa))->toBe(['mail']);
});

it('respeta las preferencias por tipo y canal', function () {
    app()->instance(PushSender::class, new FakePushSender);
    Preferences::save($this->rosa, [
        'charges' => ['mail' => false, 'push' => true],
        'payments' => ['mail' => false, 'push' => false],
    ]);

    $charges = new ChargesCreated('Torres del Sol', [], 'Bs. 0,00', 'https://x');
    $payments = new PaymentRegistered('Torres del Sol', 'A-101', 'Bs. 500,00', '15/12/2026', '000001', 'https://x');
    $late = new LateFeeReminder('Torres del Sol', 'A-101', [], 'Bs. 0,00', 'https://x');

    expect($charges->via($this->rosa))->toBe([PushChannel::class])
        ->and($payments->via($this->rosa))->toBe([])
        ->and($late->via($this->rosa))->toBe(['mail', PushChannel::class])
        // Exportaciones no tiene push.
        ->and((new ExportReady(new Export, 'Torres del Sol'))->via($this->rosa))->toBe(['mail']);

    expect(Preferences::of($this->rosa))->toMatchArray([
        'charges' => ['mail' => false, 'push' => true],
        'payments' => ['mail' => false, 'push' => false],
        'late_fees' => ['mail' => true, 'push' => true],
    ]);
});

it('el canal push encola el envío solo si la persona tiene dispositivos', function () {
    Queue::fake();
    app()->instance(PushSender::class, new FakePushSender);
    $notification = new PaymentRegistered('Torres del Sol', 'A-101', 'Bs. 500,00', '15/12/2026', '000001', 'https://x');

    app(PushChannel::class)->send($this->rosa, $notification);
    Queue::assertNothingPushed();

    pushDevice($this->rosa, 'fcm-rosa');
    app(PushChannel::class)->send($this->rosa, $notification);

    Queue::assertPushed(SendPush::class, fn (SendPush $job) => $job->userId === $this->rosa->id
        && $job->message['title'] === 'Torres del Sol: recibimos tu pago'
        && $job->message['link'] === 'app://payments'
        && $job->tokenIds === null);
});

it('el envío borra los tokens inválidos y reintenta los que fallaron por cuota', function () {
    Queue::fake();
    $ok = pushDevice($this->rosa, 'fcm-ok');
    $gone = pushDevice($this->rosa, 'fcm-gone');
    $busy = pushDevice($this->rosa, 'fcm-busy');
    $sender = new FakePushSender(['fcm-gone' => PushResult::InvalidToken, 'fcm-busy' => PushResult::Retry]);
    $message = (new PushMessage('Hola', 'Un aviso'))->toArray();

    (new SendPush($this->rosa->id, $message))->handle($sender);

    expect(array_column($sender->sent, 'token'))->toBe(['fcm-ok', 'fcm-gone', 'fcm-busy'])
        ->and(DeviceToken::query()->pluck('token')->sort()->values()->all())->toBe(['fcm-busy', 'fcm-ok']);
    Queue::assertPushed(SendPush::class, fn (SendPush $job) => $job->tokenIds === [$busy->id] && $job->attempt === 1);

    // El último reintento no vuelve a la cola.
    Queue::fake();
    (new SendPush($this->rosa->id, $message, [$busy->id], count(SendPush::BACKOFF)))->handle($sender);
    Queue::assertNothingPushed();
    expect($ok->exists)->toBeTrue();
});

it('FCM: manda con el token de acceso y traduce las respuestas', function () {
    Cache::put('fcm.access-token.'.md5(fcmCredentials()['client_email']), 'acceso-google', now()->addMinutes(50));
    Http::fake([
        '*/messages:send' => Http::sequence()
            ->push(['name' => 'projects/condo-prueba/messages/1'])
            ->push(['error' => ['code' => 404, 'message' => 'Requested entity was not found.', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
            ->push(['error' => ['code' => 429, 'message' => 'Quota exceeded']], 429)
            ->push(['error' => ['code' => 400, 'message' => 'The registration token is not a valid FCM registration token', 'details' => [['errorCode' => 'INVALID_ARGUMENT']]]], 400)
            ->push(['error' => ['code' => 403, 'message' => 'Permission denied']], 403),
    ]);
    $sender = new FcmSender(fcmCredentials());
    $message = new PushMessage('Torres del Sol: cargos nuevos', 'Total: Bs. 1.000,00.', 'app://charges', 'cargos');

    expect($sender->send('fcm-1', $message))->toBe(PushResult::Sent)
        ->and($sender->send('fcm-2', $message))->toBe(PushResult::InvalidToken)
        ->and($sender->send('fcm-3', $message))->toBe(PushResult::Retry)
        ->and($sender->send('fcm-4', $message))->toBe(PushResult::InvalidToken)
        ->and($sender->send('fcm-5', $message))->toBe(PushResult::Failed);

    Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://fcm.googleapis.com/v1/projects/condo-prueba/messages:send'
        && $request->hasHeader('Authorization', 'Bearer acceso-google')
        && $request['message']['token'] === 'fcm-1'
        && $request['message']['notification']['title'] === 'Torres del Sol: cargos nuevos'
        && $request['message']['data']['link'] === 'app://charges'
        && $request['message']['android']['collapse_key'] === 'cargos');
});

it('FCM: pide el token de acceso firmando con la clave de la cuenta de servicio', function () {
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    if ($key === false) {
        $this->markTestSkipped('OpenSSL no puede generar claves en este entorno.');
    }
    openssl_pkey_export($key, $pem);
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'acceso-nuevo', 'expires_in' => 3599]),
        '*/messages:send' => Http::response(['name' => 'x']),
    ]);

    $sender = new FcmSender([...fcmCredentials(), 'private_key' => $pem]);
    expect($sender->send('fcm-1', new PushMessage('Hola', 'Aviso')))->toBe(PushResult::Sent);
    $sender->send('fcm-2', new PushMessage('Hola', 'Aviso'));

    // El token de acceso se pide una sola vez y se firma con RS256.
    Http::assertSentCount(3);
    Http::assertSent(function (HttpRequest $request) use ($key) {
        if ($request->url() !== 'https://oauth2.googleapis.com/token') {
            return false;
        }
        [$header, $claims, $signature] = explode('.', $request['assertion']);
        $decode = fn (string $part) => base64_decode(strtr($part, '-_', '+/'));

        return json_decode($decode($claims), true)['scope'] === 'https://www.googleapis.com/auth/firebase.messaging'
            && openssl_verify($header.'.'.$claims, $decode($signature), openssl_pkey_get_details($key)['key'], OPENSSL_ALGO_SHA256) === 1;
    });
    Http::assertSent(fn (HttpRequest $request) => $request->hasHeader('Authorization', 'Bearer acceso-nuevo'));
});

it('lee las credenciales de FCM del archivo y descarta las que no sirven', function () {
    $dir = sys_get_temp_dir().'/fcm-'.uniqid();
    mkdir($dir);
    file_put_contents($dir.'/ok.json', json_encode([...fcmCredentials(), 'type' => 'service_account']));
    file_put_contents($dir.'/sin-clave.json', json_encode(['project_id' => 'x', 'client_email' => 'y']));
    file_put_contents($dir.'/roto.json', '{');

    expect(FcmSender::credentials($dir.'/ok.json'))->toBe(fcmCredentials())
        ->and(FcmSender::credentials($dir.'/sin-clave.json'))->toBeNull()
        ->and(FcmSender::credentials($dir.'/roto.json'))->toBeNull()
        ->and(FcmSender::credentials($dir.'/no-existe.json'))->toBeNull()
        ->and(FcmSender::credentials(null))->toBeNull();

    array_map('unlink', glob($dir.'/*'));
    rmdir($dir);
});

it('generar cargos manda un solo aviso por persona con todos sus cargos', function () {
    Notification::fake();
    ($this->inCondo)(fn () => app(SaveAccountRate::class)->handle($this->expen, [
        'effective_from' => CarbonImmutable::parse('2026-01-01'), 'method' => RateMethod::Aliquot,
        'amount' => 100_000, 'amounts_by_type' => null, 'overrides' => [],
    ]));

    ($this->inCondo)(fn () => app(GenerateCharges::class)->handle($this->expen, CarbonImmutable::parse('2026-12-01')));

    Notification::assertSentToTimes($this->rosa, ChargesCreated::class, 1);
    Notification::assertSentTo($this->rosa, ChargesCreated::class, function (ChargesCreated $notification) {
        $mail = $notification->toMail($this->rosa);
        $lines = implode(' ', $mail->introLines);

        return count($notification->charges) === 2
            && $notification->total === 'Bs. 1.000,00'
            && $mail->subject === 'Torres del Sol: tenés 2 cargos nuevos'
            && str_contains($lines, 'A-101') && str_contains($lines, 'A-102')
            && $notification->toPush($this->rosa)->link === 'app://charges';
    });

    // Repetir la generación no crea cargos ni vuelve a avisar.
    expect(fn () => ($this->inCondo)(fn () => app(GenerateCharges::class)->handle($this->expen, CarbonImmutable::parse('2026-12-01'))))
        ->toThrow(ValidationException::class);
    Notification::assertSentToTimes($this->rosa, ChargesCreated::class, 1);
});

it('un cargo individual avisa al responsable de pago', function () {
    Notification::fake();

    ($this->login)(($this->member)(CondominiumRole::Accountant))->post('/condominio/cobranza/cargos/nuevo', [
        'unit_id' => $this->a101->id, 'account_id' => $this->expen->id, 'concept' => 'Reparación de puerta',
        'amount' => '150,00', 'period' => '2026-12', 'due_date' => '2026-12-20',
    ])->assertSessionHasNoErrors();

    Notification::assertSentTo($this->rosa, ChargesCreated::class, fn (ChargesCreated $notification) => $notification->charges === [
        ['unit' => 'A-101', 'concept' => 'Reparación de puerta', 'amount' => 'Bs. 150,00', 'due_date' => '20/12/2026'],
    ] && $notification->toMail($this->rosa)->subject === 'Torres del Sol: tenés un cargo nuevo');
});

it('registrar un abono avisa al responsable de pago con el recibo', function () {
    Notification::fake();
    Storage::fake('local');

    ($this->login)(($this->member)(CondominiumRole::Accountant))->post('/condominio/cobranza/abonos', [
        'unit_id' => $this->a101->id, 'method' => 'transfer', 'amount' => '500,00',
        'paid_on' => '2026-12-15', 'reference' => 'TRX-1', 'notes' => '',
    ])->assertSessionHasNoErrors();

    Notification::assertSentTo($this->rosa, PaymentRegistered::class, function (PaymentRegistered $notification) {
        $mail = $notification->toMail($this->rosa);

        return $mail->subject === 'Torres del Sol: recibimos tu pago'
            && str_contains(implode(' ', $mail->introLines), 'Bs. 500,00 del 15/12/2026 para A-101')
            && str_contains(implode(' ', $mail->introLines), 'N.º 000001');
    });
});

it('un pago avisado llega a quienes cobran, no al resto', function () {
    Notification::fake();
    Storage::fake('local');
    $accountant = ($this->member)(CondominiumRole::Accountant);
    $board = ($this->member)(CondominiumRole::Board, 'Directorio');

    ($this->login)($this->rosa)->post('/condominio/cobranza/mis-pagos', [
        'unit_id' => $this->a101->id, 'method' => 'transfer', 'amount' => '500,00', 'paid_on' => '2026-12-15',
        'reference' => 'TRX-77', 'notes' => '', 'receipt' => UploadedFile::fake()->image('transferencia.jpg'),
    ])->assertSessionHasNoErrors();

    Notification::assertSentTo($accountant, PaymentRequestSubmitted::class, function (PaymentRequestSubmitted $notification) use ($accountant) {
        $mail = $notification->toMail($accountant);

        return $mail->subject === 'Torres del Sol: pago avisado por A-101'
            && str_contains(implode(' ', $mail->introLines), 'Rosa Quispe avisó un pago de Bs. 500,00');
    });
    Notification::assertNotSentTo([$board, $this->rosa], PaymentRequestSubmitted::class);
});

it('la pantalla de ajustes muestra y guarda las preferencias', function () {
    $this->actingAs($this->rosa)->get('/settings/notifications')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/notifications')
            ->has('types', count(NotificationType::cases()))
            ->where('types.0.type', 'charges')
            ->where('types.0.mail', true)
            ->where('types.8.type', 'exports')
            ->where('types.8.has_push', false)
            ->where('push_enabled', false)
            ->where('has_devices', false));

    $this->actingAs($this->rosa)->put('/settings/notifications', ['preferences' => [
        'charges' => ['mail' => false, 'push' => true],
        'announcements' => ['mail' => '0', 'push' => '1'],
    ]])->assertRedirect('/settings/notifications');

    expect(NotificationPreference::query()->where('user_id', $this->rosa->id)->count())->toBe(2)
        ->and(Preferences::wants($this->rosa, NotificationType::Charges, 'mail'))->toBeFalse()
        ->and(Preferences::wants($this->rosa, NotificationType::Announcements, 'mail'))->toBeFalse()
        ->and(Preferences::wants($this->rosa, NotificationType::Announcements, 'push'))->toBeTrue()
        ->and(Preferences::wants($this->rosa, NotificationType::Payments, 'mail'))->toBeTrue();

    $this->actingAs($this->rosa)->put('/settings/notifications', ['preferences' => ['otro' => ['mail' => true, 'push' => true]]])
        ->assertSessionHasErrors('preferences');
    $this->actingAs($this->rosa)->put('/settings/notifications', ['preferences' => ['charges' => ['mail' => 'quizás']]])
        ->assertSessionHasErrors(['preferences.charges.mail', 'preferences.charges.push']);
});

it('la app ve y cambia las preferencias por la API', function () {
    app()->instance(PushSender::class, new FakePushSender);
    $session = $this->rosa->createToken('Teléfono', ['*'], now()->addDays(90))->plainTextToken;
    pushDevice($this->rosa, 'fcm-rosa');

    $this->withToken($session)->getJson('/api/v1/notification-preferences')
        ->assertOk()
        ->assertJsonPath('data.push_enabled', true)
        ->assertJsonPath('data.has_devices', true)
        ->assertJsonPath('data.types.1.type', 'payments')
        ->assertJsonPath('data.types.1.push', true);

    $this->withToken($session)->putJson('/api/v1/notification-preferences', ['preferences' => ['payments' => ['mail' => true, 'push' => false]]])
        ->assertOk()
        ->assertJsonPath('data.types.1.push', false)
        ->assertJsonPath('data.types.0.push', true);

    $this->withToken($session)->putJson('/api/v1/notification-preferences', ['preferences' => []])->assertUnprocessable();

    $this->flushHeaders();
    app('auth')->forgetGuards();
    $this->getJson('/api/v1/notification-preferences')->assertUnauthorized();
});
