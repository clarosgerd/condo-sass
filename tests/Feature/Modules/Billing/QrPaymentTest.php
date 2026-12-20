<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Actions\VoidCharge;
use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Notifications\PaymentRegistered;
use App\Modules\Billing\Support\LedgerBalance;
use App\Modules\Payments\Actions\EnableSimulator;
use App\Modules\Payments\Enums\IntentStatus;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Providers\SimulatedProvider;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * W1 (PAY-02): el residente paga sus expensas por QR, en la web y en la API, y el abono sale solo.
 */

beforeEach(function () {
    // En La Paz todavía es 16; en UTC ya es 17.
    $this->travelTo(CarbonImmutable::parse('2026-12-16 21:00', 'America/La_Paz')->utc());
    config(['payments.simulator' => true]);
    Notification::fake();
    [$this->a, $this->b] = Condominium::factory()->count(2)->create(['timezone' => 'America/La_Paz', 'currency' => 'BOB']);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => app(TenantContext::class)->run(($condominium ?? $this->a)->id, $callback);
    $this->charge = fn (Unit $unit, string $month, int $amount): Charge => ($this->in)(fn () => app(CreateCharge::class)->handle(Account::query()->where('code', 'EXPEN')->sole(), [
        'unit_id' => $unit->id, 'concept' => 'Expensas '.$month, 'amount' => $amount,
        'period' => CarbonImmutable::parse($month.'-01'), 'due_date' => CarbonImmutable::parse($month.'-10'),
    ]));
    $resident = function (string $name, string $relation, Unit $unit): User {
        $email = strtolower($name).'@demo.test';
        $user = User::factory()->create(['email' => $email]);
        ($this->in)(fn () => app(AddResident::class)->handle($unit, ['name' => $name, 'email' => $email, 'relation' => $relation, 'is_primary' => true, 'is_billing_contact' => $relation === 'owner']));

        return $user;
    };

    app(EnsureSystemAccounts::class)->handle($this->a->id);
    app(EnsureSystemAccounts::class)->handle($this->b->id);
    [$this->unit, $this->other] = ($this->in)(fn () => [Unit::factory()->create(['code' => 'A-101']), Unit::factory()->create(['code' => 'A-102'])]);
    $this->ana = $resident('Ana', 'owner', $this->unit);
    $this->luis = $resident('Luis', 'owner', $this->other);
    // Cargados en desorden: se pagan por antigüedad.
    $this->dec = ($this->charge)($this->unit, '2026-12', 30_000);
    $this->oct = ($this->charge)($this->unit, '2026-10', 10_000);
    $this->nov = ($this->charge)($this->unit, '2026-11', 20_000);

    $this->enable = fn () => ($this->in)(fn () => app(EnableSimulator::class)->handle());
    $this->as = fn (User $user) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->a->id]);
    $this->url = '/condominio/cobranza/mis-pagos/pagar/'.$this->unit->id;
    $this->start = function (Charge $last): PaymentIntent {
        ($this->as)($this->ana)->post($this->url, ['last_charge_id' => $last->id])->assertRedirect();

        return PaymentIntent::anyOwner()->latest('id')->firstOrFail();
    };
    $this->simulate = fn (PaymentIntent $intent, string $scenario) => ($this->as)($this->ana)->post("/condominio/pagos-qr/{$intent->id}/simular", ['scenario' => $scenario]);
    $this->status = fn (Charge $charge): ChargeStatus => ($this->in)(fn () => Charge::query()->findOrFail($charge->id)->status);
});

it('elige hasta noviembre, paga y quedan el abono, el recibo y el aviso', function () {
    ($this->enable)();
    ($this->as)($this->ana)->get($this->url)->assertInertia(fn (Assert $page) => $page
        ->where('charges', [
            ['id' => $this->oct->id, 'concept' => 'Expensas 2026-10', 'due_date' => '2026-10-10', 'balance' => 10_000, 'total' => 10_000],
            ['id' => $this->nov->id, 'concept' => 'Expensas 2026-11', 'due_date' => '2026-11-10', 'balance' => 20_000, 'total' => 30_000],
            ['id' => $this->dec->id, 'concept' => 'Expensas 2026-12', 'due_date' => '2026-12-10', 'balance' => 30_000, 'total' => 60_000],
        ]));

    // Un monto mandado desde el navegador no cuenta.
    $this->post($this->url, ['last_charge_id' => $this->nov->id, 'amount' => 1])->assertRedirect();
    $intent = PaymentIntent::anyOwner()->sole();
    expect($intent->amount)->toBe(30_000)->and($intent->description)->toBe('Expensas A-101');
    $this->get("/condominio/pagos-qr/{$intent->id}")->assertInertia(fn (Assert $page) => $page
        ->where('intent.status', 'pending')->where('intent.title', 'Expensas de A-101')->where('intent.simulated', true)
        ->has('intent.qr_image')->where('intent.receipt_url', null)->has('scenarios', 6));
    $this->get('/condominio/cobranza/mis-pagos')->assertInertia(fn (Assert $page) => $page->where('automatic_qr', true)->where('intents.0.id', $intent->id));

    ($this->simulate)($intent, 'repeated_notice')->assertRedirect("/condominio/pagos-qr/{$intent->id}");

    $payment = ($this->in)(fn () => Payment::query()->sole());
    expect($payment->amount)->toBe(30_000)
        ->and($payment->method)->toBe(PaymentMethod::Qr)
        ->and($payment->paid_on->toDateString())->toBe('2026-12-16')
        ->and($payment->payment_intent_id)->toBe($intent->id)
        ->and(($this->status)($this->oct))->toBe(ChargeStatus::Paid)
        ->and(($this->status)($this->nov))->toBe(ChargeStatus::Paid)
        ->and(($this->status)($this->dec))->toBe(ChargeStatus::Pending)
        ->and(($this->in)(fn () => LedgerBalance::forUnit($this->unit->id)))->toBe(30_000);
    Notification::assertSentToTimes($this->ana, PaymentRegistered::class, 1);

    $this->get("/condominio/pagos-qr/{$intent->id}")->assertInertia(fn (Assert $page) => $page
        ->where('intent.status', 'paid')->where('intent.qr_image', null)->where('intent.payment_id', $payment->id));
    $this->get("/condominio/cobranza/mis-pagos/abonos/{$payment->id}/recibo")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get('/condominio/cobranza/mis-pagos')->assertInertia(fn (Assert $page) => $page->has('intents', 0));
});

it('sin cuenta de cobro no se ofrece, y no se genera nada', function () {
    ($this->as)($this->ana)->get('/condominio/cobranza/mis-pagos')->assertInertia(fn (Assert $page) => $page->where('automatic_qr', false));
    $this->get($this->url)->assertNotFound();
    $this->post($this->url, ['last_charge_id' => $this->oct->id])->assertSessionHasErrors('last_charge_id');

    expect(PaymentIntent::anyOwner()->count())->toBe(0);
});

it('solo paga sus unidades, ve sus cobros y elige cargos de esa unidad', function () {
    ($this->enable)();
    $intent = ($this->start)($this->oct);

    ($this->as)($this->luis)->get($this->url)->assertForbidden();
    $this->post($this->url, ['last_charge_id' => $this->oct->id])->assertForbidden();
    $this->get("/condominio/pagos-qr/{$intent->id}")->assertForbidden();
    $this->delete("/condominio/pagos-qr/{$intent->id}")->assertForbidden();
    $this->post("/condominio/pagos-qr/{$intent->id}/simular", ['scenario' => 'paid'])->assertForbidden();
    $this->post('/condominio/cobranza/mis-pagos/pagar/'.$this->other->id, ['last_charge_id' => $this->oct->id])->assertSessionHasErrors('last_charge_id');

    expect($intent->refresh()->status)->toBe(IntentStatus::Pending);
});

it('un QR nuevo cancela el anterior, salvo que ya estuviera pagado', function () {
    ($this->enable)();
    $first = ($this->start)($this->oct);
    $second = ($this->start)($this->nov);
    expect($first->refresh()->status)->toBe(IntentStatus::Cancelled);

    // Pagó octubre y noviembre, y el aviso todavía no llegó.
    SimulatedProvider::put($second, 'paid', $second->amount);
    $third = ($this->start)($this->dec);
    expect($second->refresh()->status)->toBe(IntentStatus::Paid)->and($third->amount)->toBe(30_000);
});

it('cancelarlo lo deja sin efecto', function () {
    ($this->enable)();
    $intent = ($this->start)($this->oct);

    $this->delete("/condominio/pagos-qr/{$intent->id}")->assertRedirect('/condominio/cobranza/mis-pagos');
    expect($intent->refresh()->status)->toBe(IntentStatus::Cancelled);
    $this->get("/condominio/pagos-qr/{$intent->id}")->assertInertia(fn (Assert $page) => $page->where('intent.qr_image', null));
});

it('si un cargo se anuló mientras tanto, la plata cubre los demás', function () {
    ($this->enable)();
    $intent = ($this->start)($this->nov);
    ($this->in)(fn () => app(VoidCharge::class)->handle($this->oct, 'Error'));
    ($this->simulate)($intent, 'paid');

    expect(($this->status)($this->nov))->toBe(ChargeStatus::Paid)
        ->and(($this->status)($this->dec))->toBe(ChargeStatus::Partial)
        ->and(($this->in)(fn () => LedgerBalance::forUnit($this->unit->id)))->toBe(20_000);
});

it('si ya se pagó de otra forma, queda a favor', function () {
    ($this->enable)();
    $intent = ($this->start)($this->dec);
    ($this->in)(fn () => app(RegisterPayment::class)->handle(['unit_id' => $this->unit->id, 'method' => PaymentMethod::Cash, 'amount' => 60_000, 'paid_on' => CarbonImmutable::parse('2026-12-16')]));
    ($this->simulate)($intent, 'paid');

    expect($intent->refresh()->status)->toBe(IntentStatus::Paid)
        ->and(($this->in)(fn () => LedgerBalance::forUnit($this->unit->id)))->toBe(-60_000);
});

it('otro monto o un pago tardío no crean el abono y se le explica', function (string $scenario) {
    ($this->enable)();
    $intent = ($this->start)($this->oct);
    ($this->simulate)($intent, $scenario);

    expect(($this->in)(fn () => Payment::query()->count()))->toBe(0);
    $this->get("/condominio/pagos-qr/{$intent->id}")->assertInertia(fn (Assert $page) => $page->where('intent.status', 'mismatch')->whereNot('intent.review_label', null));
    $this->get('/condominio/cobranza/mis-pagos')->assertInertia(fn (Assert $page) => $page->where('intents.0.status', 'mismatch'));
    Notification::assertNothingSentTo($this->ana);
})->with(['wrong_amount', 'late']);

it('si el banco no responde, lo dice y no rompe', function () {
    ($this->enable)();
    $intent = ($this->start)($this->oct);
    ($this->simulate)($intent, 'down')->assertRedirect();

    $this->from($this->url)->post($this->url, ['last_charge_id' => $this->oct->id])->assertSessionHasErrors('last_charge_id');
    $this->delete("/condominio/pagos-qr/{$intent->id}")->assertRedirect();
    expect($intent->refresh()->status)->toBe(IntentStatus::Pending);
});

it('la app paga igual que la web', function () {
    $api = function (User $user, string $method, string $uri, array $data = []): TestResponse {
        app('auth')->forgetGuards();

        return $this->withToken($user->createToken('Teléfono')->plainTextToken)->json($method, '/api/v1/'.$uri, $data, ['X-Condominium-Id' => (string) $this->a->id]);
    };
    $api($this->ana, 'GET', "units/{$this->unit->id}/qr")->assertOk()->assertJsonPath('data.available', false);
    ($this->enable)();
    $api($this->ana, 'GET', "units/{$this->unit->id}/qr")->assertJsonPath('data.available', true)->assertJsonPath('data.charges.1.total', 30_000);
    $api($this->luis, 'GET', "units/{$this->unit->id}/qr")->assertForbidden();

    $api($this->ana, 'POST', "units/{$this->unit->id}/qr", [])->assertUnprocessable()->assertJsonStructure(['error' => ['fields' => ['last_charge_id']]]);
    $id = $api($this->ana, 'POST', "units/{$this->unit->id}/qr", ['last_charge_id' => $this->oct->id])->assertCreated()
        ->assertJsonPath('data.status.value', 'pending')->assertJsonPath('data.amount', 10_000)->assertJsonPath('data.simulated', true)->json('data.id');
    $api($this->luis, 'GET', "payment-intents/{$id}")->assertForbidden();
    $api($this->luis, 'DELETE', "payment-intents/{$id}")->assertForbidden();

    $intent = PaymentIntent::anyOwner()->findOrFail($id);
    SimulatedProvider::put($intent, 'paid', $intent->amount);
    $api($this->ana, 'DELETE', "payment-intents/{$id}")->assertOk()->assertJsonPath('data.status.value', 'paid')
        ->assertJsonPath('data.payment_id', ($this->in)(fn () => Payment::query()->sole()->id))->assertJsonPath('data.qr_image', null);
});

it('otro condominio no ve el cobro', function () {
    ($this->enable)();
    $intent = ($this->start)($this->oct);
    ($this->in)(function () {
        $unit = Unit::factory()->create(['code' => 'B-1']);
        app(AddResident::class)->handle($unit, ['name' => 'Ana', 'email' => 'ana@demo.test', 'relation' => 'owner', 'is_primary' => true]);
    }, $this->b);

    $this->actingAs($this->ana)->withSession([ResolveCondominium::SESSION_KEY => $this->b->id])->get("/condominio/pagos-qr/{$intent->id}")->assertNotFound();
});
