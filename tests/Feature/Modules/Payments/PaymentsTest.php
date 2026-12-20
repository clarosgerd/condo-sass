<?php

declare(strict_types=1);

use App\Modules\Payments\Actions\CheckIntents;
use App\Modules\Payments\Actions\CloseIntent;
use App\Modules\Payments\Actions\CreateIntent;
use App\Modules\Payments\Actions\EnableSimulator;
use App\Modules\Payments\Actions\FindPaymentAccount;
use App\Modules\Payments\Actions\ReceiveNotice;
use App\Modules\Payments\Actions\SavePaymentAccount;
use App\Modules\Payments\Actions\SettleIntent;
use App\Modules\Payments\Actions\SimulatePayment;
use App\Modules\Payments\Enums\IntentStatus;
use App\Modules\Payments\Enums\NoticeResult;
use App\Modules\Payments\Enums\ProviderKey;
use App\Modules\Payments\Enums\ReviewReason;
use App\Modules\Payments\Enums\Scenario;
use App\Modules\Payments\Events\PaymentConfirmed;
use App\Modules\Payments\Exceptions\CannotApplyPayment;
use App\Modules\Payments\Exceptions\NoPaymentAccount;
use App\Modules\Payments\Exceptions\ProviderDisabled;
use App\Modules\Payments\Exceptions\ProviderUnavailable;
use App\Modules\Payments\Jobs\ProcessNotice;
use App\Modules\Payments\Models\PaymentAccount;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Models\WebhookNotice;
use App\Modules\Payments\Providers\SimulatedProvider;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Audit\Activity;
use App\Shared\Tenancy\NoTenantContextException;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

/*
 * V1–V3: cuentas de cobro, simulador, avisos y confirmación sin duplicar.
 */

beforeEach(function () {
    config(['payments.simulator' => true]);
    [$this->a, $this->b] = Condominium::factory()->count(2)->create();
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => app(TenantContext::class)->run(($condominium ?? $this->a)->id, $callback);
    $this->data = fn (): array => ['purpose' => 'prueba', 'subject' => ['id' => 7], 'description' => 'Expensas de diciembre de 2026 de A-101', 'amount' => 35000, 'expires_at' => CarbonImmutable::now()->addDay()];
    $this->intent = fn (): PaymentIntent => ($this->in)(function () {
        app(EnableSimulator::class)->handle();

        return app(CreateIntent::class)->handle(($this->data)());
    });
    $this->simulate = fn (PaymentIntent $intent, Scenario $scenario) => ($this->in)(fn () => app(SimulatePayment::class)->handle($intent, $scenario));
    // Cada pago confirmado, con el condominio en el que se registró.
    $this->confirmed = [];
    Event::listen(PaymentConfirmed::class, function (PaymentConfirmed $event) {
        $this->confirmed[] = [$event->reference, $event->amount, app(TenantContext::class)->id()];
    });
});

it('genera un QR y lo da por pagado una sola vez', function () {
    $intent = ($this->intent)();
    expect($intent->status)->toBe(IntentStatus::Pending)
        ->and($intent->reference)->toStartWith('CO-')
        ->and($intent->description)->toBe('Expensas de diciembre de 2026')
        ->and($intent->qr_image)->toStartWith('data:image/svg+xml;base64,');

    ($this->simulate)($intent, Scenario::RepeatedNotice);

    expect($intent->refresh()->status)->toBe(IntentStatus::Paid)
        ->and($intent->paid_amount)->toBe(35000)
        ->and($this->confirmed)->toBe([[$intent->reference, 35000, $this->a->id]])
        ->and(WebhookNotice::query()->orderBy('id')->pluck('result')->all())->toBe([NoticeResult::Processed, NoticeResult::Duplicate]);

    app(CheckIntents::class)->handle();
    expect($this->confirmed)->toHaveCount(1);
});

it('dos avisos a la vez registran un solo pago', function () {
    $intent = ($this->intent)();
    Queue::fake();
    ($this->simulate)($intent, Scenario::Paid);

    // Mientras el primero espera la respuesta del banco, entra el segundo y termina antes.
    $nested = false;
    DB::listen(function ($query) use (&$nested, $intent) {
        if (! $nested && str_contains($query->sql, 'payment_simulations') && str_starts_with($query->sql, 'select')) {
            $nested = true;
            app(SettleIntent::class)->handle($intent->id);
        }
    });

    expect(app(SettleIntent::class)->handle($intent->id))->toBe(IntentStatus::Paid)
        ->and($nested)->toBeTrue()
        ->and($this->confirmed)->toHaveCount(1);
});

it('lo que no calza queda en revisión y no se registra solo', function (Scenario $scenario, ReviewReason $reason, int $paid) {
    $intent = ($this->intent)();
    ($this->simulate)($intent, $scenario);

    expect($intent->refresh()->status)->toBe(IntentStatus::Mismatch)
        ->and($intent->review_reason)->toBe($reason)
        ->and($intent->paid_amount)->toBe($paid)
        ->and($this->confirmed)->toBe([]);
})->with([
    'otro monto' => [Scenario::WrongAmount, ReviewReason::Amount, 35100],
    'pago tardío' => [Scenario::Late, ReviewReason::Late, 35000],
]);

it('si el pago no se puede aplicar, queda en revisión sin dejar nada a medias', function () {
    $intent = ($this->intent)();
    Event::listen(PaymentConfirmed::class, function () {
        DB::table('payment_simulations')->insert(['reference' => 'A-MEDIAS', 'state' => 'pending', 'amount' => 1]);
        throw new CannotApplyPayment('El cargo se anuló.');
    });
    ($this->simulate)($intent, Scenario::Paid);

    expect($intent->refresh()->review_reason)->toBe(ReviewReason::Unapplied)
        ->and(DB::table('payment_simulations')->where('reference', 'A-MEDIAS')->exists())->toBeFalse();
});

it('si registrar el pago falla, el cobro sigue pendiente y se reintenta', function () {
    $intent = ($this->intent)();
    $fails = true;
    Event::listen(PaymentConfirmed::class, function () use (&$fails) {
        if ($fails) {
            throw new RuntimeException('Se cayó la base.');
        }
    });

    expect(fn () => ($this->simulate)($intent, Scenario::Paid))->toThrow(RuntimeException::class);
    expect($intent->refresh()->status)->toBe(IntentStatus::Pending);

    $fails = false;
    app(CheckIntents::class)->handle();
    expect($intent->refresh()->status)->toBe(IntentStatus::Paid);
});

it('si el banco no responde, el cobro espera y lo levanta la consulta periódica', function () {
    $intent = ($this->intent)();
    expect(fn () => ($this->simulate)($intent, Scenario::Down))->toThrow(ProviderUnavailable::class);
    $this->artisan('cobros:consultar')->assertSuccessful();
    expect($intent->refresh()->status)->toBe(IntentStatus::Pending);

    // Vuelve, y el aviso se perdió.
    SimulatedProvider::put($intent, 'paid', $intent->amount);
    $this->artisan('cobros:consultar')->assertSuccessful();
    expect($intent->refresh()->status)->toBe(IntentStatus::Paid)->and($this->confirmed)->toHaveCount(1);
});

it('un QR vencido se cierra, y si igual se paga se detecta', function () {
    $intent = ($this->intent)();
    $this->travel(25)->hours();
    app(CheckIntents::class)->handle();
    expect($intent->refresh()->status)->toBe(IntentStatus::Expired);

    SimulatedProvider::put($intent, 'paid', $intent->amount);
    $this->travel(2)->hours();
    app(CheckIntents::class)->handle();
    expect($intent->refresh()->review_reason)->toBe(ReviewReason::Late);
});

it('cancelar un QR recién pagado lo registra en vez de cancelarlo', function () {
    $intent = ($this->intent)();
    SimulatedProvider::put($intent, 'paid', $intent->amount);

    expect(app(CloseIntent::class)->handle($intent->id, IntentStatus::Cancelled))->toBe(IntentStatus::Paid);
});

it('el aviso pide las credenciales de la cuenta y no las guarda', function () {
    $intent = ($this->intent)();
    SimulatedProvider::put($intent, 'paid', $intent->amount);
    $credentials = $intent->account->credentials;
    $send = fn (string $password, string $reference, string $provider = 'simulated') => $this->withBasicAuth($credentials['notice_user'], $password)
        ->postJson("/webhooks/pagos/{$provider}", ['alias' => $reference, 'nombreCliente' => 'Patricia']);

    $send('otra', $intent->reference)->assertUnauthorized();
    $send($credentials['notice_password'], 'CO-NOEXISTE')->assertUnauthorized();
    $send($credentials['notice_password'], $intent->reference, 'banco')->assertNotFound();
    expect($intent->refresh()->status)->toBe(IntentStatus::Pending);

    $send($credentials['notice_password'], $intent->reference)->assertOk()->assertJson(['codigo' => '0000']);
    expect($intent->refresh()->status)->toBe(IntentStatus::Paid);

    $raw = json_encode(DB::table('webhook_inbox')->get());
    expect($raw)->not->toContain($credentials['notice_password'])->not->toContain('Patricia');
});

it('solo se simula un cobro simulado', function () {
    $intent = ($this->intent)();
    DB::table('payment_accounts')->update(['provider' => 'sip']);

    expect(fn () => ($this->simulate)($intent->fresh(), Scenario::Paid))->toThrow(ProviderDisabled::class)
        ->and(app(ReceiveNotice::class)->handle(ProviderKey::Simulated, ['alias' => $intent->reference], 'u', 'p'))->toBeFalse()
        ->and(($this->in)(fn () => app(FindPaymentAccount::class)->handle()))->toBeNull();
});

it('un aviso falso no da nada por pagado', function () {
    $intent = ($this->intent)();
    $credentials = $intent->account->credentials;

    $this->withBasicAuth($credentials['notice_user'], $credentials['notice_password'])
        ->postJson('/webhooks/pagos/simulated', ['alias' => $intent->reference, 'monto' => 350])->assertOk();

    expect($intent->refresh()->status)->toBe(IntentStatus::Pending)
        ->and(WebhookNotice::query()->sole()->result)->toBe(NoticeResult::Unconfirmed);
});

it('un aviso que falla siempre queda anotado', function () {
    $intent = ($this->intent)();
    $notice = WebhookNotice::query()->create(['provider' => ProviderKey::Simulated, 'intent_id' => $intent->id, 'body' => [], 'result' => NoticeResult::Received]);
    (new ProcessNotice($notice->id))->failed(new ProviderUnavailable('detalle del banco'));

    expect($notice->refresh()->result)->toBe(NoticeResult::Failed)->and($notice->error)->toBe('ProviderUnavailable');
});

it('sin cuenta propia no hay QR: nunca se usa la de la plataforma ni la de otro condominio', function () {
    app(EnableSimulator::class)->handle(platform: true);
    ($this->in)(fn () => app(EnableSimulator::class)->handle(), $this->b);

    ($this->in)(function () {
        expect(app(FindPaymentAccount::class)->handle())->toBeNull()
            ->and(fn () => app(CreateIntent::class)->handle(($this->data)()))->toThrow(NoPaymentAccount::class)
            ->and(PaymentAccount::query()->count())->toBe(0);
    });
    expect(PaymentIntent::anyOwner()->count())->toBe(0);

    // Y al revés: la plataforma no cobra con la de un condominio.
    PaymentAccount::platform()->get()->each->update(['is_active' => false]);
    expect(app(FindPaymentAccount::class)->handle(platform: true))->toBeNull();
});

it('la base rechaza un cobro con la cuenta de otro dueño', function (string $account, string $owner) {
    $accounts = [
        'condominio' => ($this->in)(fn () => app(EnableSimulator::class)->handle()),
        'plataforma' => app(EnableSimulator::class)->handle(platform: true),
    ];
    $insert = fn () => DB::table('payment_intents')->insert([
        'condominium_id' => ['otro' => $this->b->id, 'condominio' => $this->a->id, 'plataforma' => null][$owner],
        'is_platform' => $owner === 'plataforma', 'account_id' => $accounts[$account]->id, 'reference' => 'CO-X', 'purpose' => 'x',
        'subject' => '{}', 'description' => 'x', 'amount' => 100, 'expires_at' => now(),
    ]);

    expect($insert)->toThrow(QueryException::class);
})->with([
    'de otro condominio' => ['condominio', 'otro'],
    'de la plataforma' => ['plataforma', 'condominio'],
    'la plataforma con la de un condominio' => ['condominio', 'plataforma'],
]);

it('la plataforma cobra sin condominio activo, y las consultas comunes fallan cerrado', function () {
    app(EnableSimulator::class)->handle(platform: true);
    $intent = app(CreateIntent::class)->handle(($this->data)(), platform: true);

    // Aunque se procese desde un condominio, el pago se registra fuera de él.
    ($this->simulate)($intent, Scenario::Paid);
    expect($this->confirmed)->toBe([[$intent->reference, 35000, null]])
        ->and(($this->in)(fn () => PaymentIntent::query()->count()))->toBe(0)
        ->and(fn () => PaymentIntent::query()->count())->toThrow(NoTenantContextException::class)
        ->and(fn () => PaymentAccount::query()->create(['provider' => ProviderKey::Simulated, 'credentials' => []]))->toThrow(NoTenantContextException::class);
});

it('las credenciales van cifradas y no salen en respuestas ni en la auditoría', function () {
    $account = ($this->in)(fn () => app(SavePaymentAccount::class)->handle(ProviderKey::Simulated, ['notice_user' => 'u', 'notice_password' => 'secreto-123']));

    expect((string) DB::table('payment_accounts')->value('credentials'))->not->toContain('secreto-123')
        ->and($account->toJson())->not->toContain('secreto-123')->not->toContain('credentials')
        ->and(Activity::query()->where('subject_type', $account->getMorphClass())->count())->toBe(1)
        ->and((string) json_encode(Activity::query()->get()))->not->toContain('secreto-123')->not->toContain('credentials');
});

it('cambiar de cuenta no pierde los QR de la anterior', function () {
    $intent = ($this->intent)();
    $new = ($this->in)(fn () => app(SavePaymentAccount::class)->handle(ProviderKey::Simulated, ['notice_user' => 'u', 'notice_password' => 'p']));

    expect(($this->in)(fn () => app(FindPaymentAccount::class)->handle()?->id))->toBe($new->id);
    ($this->simulate)($intent, Scenario::Paid);
    expect($intent->refresh()->status)->toBe(IntentStatus::Paid);
});

it('el simulador no funciona en producción aunque esté encendido, ni si está apagado', function (string $environment, bool $enabled) {
    $intent = ($this->intent)();
    SimulatedProvider::put($intent, 'paid', $intent->amount);
    $credentials = $intent->account->credentials;
    config(['payments.simulator' => $enabled]);
    $this->app->detectEnvironment(fn () => $environment);

    expect(($this->in)(fn () => app(FindPaymentAccount::class)->handle()))->toBeNull()
        ->and(fn () => ($this->in)(fn () => app(CreateIntent::class)->handle(($this->data)())))->toThrow(NoPaymentAccount::class)
        ->and(fn () => ($this->in)(fn () => app(EnableSimulator::class)->handle()))->toThrow(ProviderDisabled::class)
        ->and(fn () => ($this->simulate)($intent, Scenario::Paid))->toThrow(ProviderDisabled::class)
        ->and(fn () => app(SettleIntent::class)->handle($intent->id))->toThrow(ProviderDisabled::class);
    $this->withBasicAuth($credentials['notice_user'], $credentials['notice_password'])
        ->postJson('/webhooks/pagos/simulated', ['alias' => $intent->reference])->assertNotFound();
    expect($intent->refresh()->status)->toBe(IntentStatus::Pending)->and($this->confirmed)->toBe([]);
})->with(['producción' => ['production', true], 'apagado' => ['staging', false]]);
