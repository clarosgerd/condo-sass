<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\StartQrPayment;
use App\Modules\Billing\Listings\QrDailyReport;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Notifications\QrPaymentInReview;
use App\Modules\Billing\Notifications\QrPaymentResolved;
use App\Modules\Billing\Support\LedgerBalance;
use App\Modules\Payments\Actions\EnableSimulator;
use App\Modules\Payments\Actions\SettleIntent;
use App\Modules\Payments\Enums\Resolution;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Providers\SimulatedProvider;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * W2 y W3 (PAY-05, PAY-07): la administración resuelve los pagos por QR que no se registraron solos y
 * compara por día lo que entró.
 */

beforeEach(function () {
    // En La Paz todavía es 16; en UTC ya es 17.
    $this->travelTo(CarbonImmutable::parse('2026-12-16 21:00', 'America/La_Paz')->utc());
    config(['payments.simulator' => true]);
    Notification::fake();
    [$this->a, $this->b] = Condominium::factory()->count(2)->create(['timezone' => 'America/La_Paz', 'currency' => 'BOB']);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => app(TenantContext::class)->run(($condominium ?? $this->a)->id, $callback);
    app(EnsureSystemAccounts::class)->handle($this->a->id);
    $this->ana = User::factory()->create(['email' => 'ana@demo.test']);
    $this->admin = User::factory()->create();
    app(AddMember::class)->handle($this->a, $this->admin, CondominiumRole::Admin);

    [$this->unit, $this->other, $this->charge] = ($this->in)(function () {
        $unit = Unit::factory()->create(['code' => 'A-101']);
        $other = Unit::factory()->create(['code' => 'A-102']);
        app(AddResident::class)->handle($unit, ['name' => 'Ana', 'email' => 'ana@demo.test', 'relation' => 'owner', 'is_primary' => true, 'is_billing_contact' => true]);
        app(EnableSimulator::class)->handle();

        return [$unit, $other, app(CreateCharge::class)->handle(Account::query()->where('code', 'EXPEN')->sole(), [
            'unit_id' => $unit->id, 'concept' => 'Expensas 2026-12', 'amount' => 30_000,
            'period' => CarbonImmutable::parse('2026-12-01'), 'due_date' => CarbonImmutable::parse('2026-12-10'),
        ])];
    });
    // Un QR de Bs. 300 por el que entró `$paid`.
    $this->pay = fn (int $paid): PaymentIntent => ($this->in)(function () use ($paid) {
        $intent = app(StartQrPayment::class)->handle($this->ana->id, $this->unit->id, $this->charge->id);
        SimulatedProvider::put($intent, 'paid', $paid);
        app(SettleIntent::class)->handle($intent->id);

        return $intent->refresh();
    });
    $this->as = fn (User $user, ?Condominium $condominium = null) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => ($condominium ?? $this->a)->id]);
    $this->url = '/condominio/cobranza/abonos/pagos-qr';
    $this->balance = fn (Unit $unit): int => ($this->in)(fn () => LedgerBalance::forUnit($unit->id));
});

it('avisa a quienes cobran y lo muestra en su pestaña', function () {
    $intent = ($this->pay)(35_000);

    Notification::assertSentToTimes($this->admin, QrPaymentInReview::class, 1);
    Notification::assertSentTo($this->admin, fn (QrPaymentInReview $notice) => $notice->unit === 'A-101' && $notice->amount === 'Bs. 350,00' && $notice->reason === 'El monto no coincide');
    ($this->as)($this->admin)->get($this->url)->assertInertia(fn (Assert $page) => $page
        ->component('condominium/billing/qr-payments/index')->where('qr_review', 1)->has('payments.data', 1)
        ->where('payments.data.0.id', $intent->id)->where('payments.data.0.paid_amount', 35_000)->where('payments.data.0.needs_review', true));
    $this->get("{$this->url}/{$intent->id}")->assertInertia(fn (Assert $page) => $page
        ->where('unit_debt', 30_000)->where('unit_id', $this->unit->id)->where('can.resolve', true));
});

it('un pago normal no avisa ni se puede resolver', function () {
    $intent = ($this->pay)(30_000);

    Notification::assertNotSentTo($this->admin, QrPaymentInReview::class);
    ($this->as)($this->admin)->post("{$this->url}/{$intent->id}/devolver", ['reason' => 'x'])->assertForbidden();
});

it('aplicarlo registra lo que entró y lo que sobra queda a favor', function () {
    $intent = ($this->pay)(35_000);
    ($this->as)($this->admin)->post("{$this->url}/{$intent->id}/aplicar", ['unit_id' => $this->unit->id])->assertRedirect("{$this->url}/{$intent->id}");

    $payment = ($this->in)(fn () => Payment::query()->sole());
    expect($payment->amount)->toBe(35_000)
        ->and($payment->recorded_by)->toBe($this->admin->id)
        ->and($payment->payment_intent_id)->toBe($intent->id)
        ->and($payment->paid_on->toDateString())->toBe('2026-12-16')
        ->and(($this->balance)($this->unit))->toBe(-5_000)
        ->and($intent->refresh()->resolution)->toBe(Resolution::Applied)
        ->and($intent->resolved_by)->toBe($this->admin->id);
    Notification::assertSentTo($this->ana, fn (QrPaymentResolved $notice) => $notice->title() === 'se aplicó tu pago' && str_contains($notice->body(), $payment->receiptLabel()));

    // Otro clic, u otra persona con la pantalla abierta.
    $this->post("{$this->url}/{$intent->id}/aplicar", ['unit_id' => $this->unit->id])->assertForbidden();
    expect(($this->in)(fn () => Payment::query()->count()))->toBe(1);

    ($this->as)($this->ana)->get("/condominio/pagos-qr/{$intent->id}")->assertInertia(fn (Assert $page) => $page->where('intent.status_label', 'Aplicado')->where('intent.payment_id', $payment->id));
    $this->get('/condominio/cobranza/mis-pagos')->assertInertia(fn (Assert $page) => $page->has('intents', 0));
});

it('se puede aplicar a otra unidad, pero no a una que no recibe cargos', function () {
    $intent = ($this->pay)(35_000);
    $inactive = ($this->in)(fn () => Unit::factory()->create(['code' => 'Z-1', 'is_active' => false]));
    ($this->as)($this->admin)->post("{$this->url}/{$intent->id}/aplicar", ['unit_id' => $inactive->id])->assertSessionHasErrors('unit_id');
    expect($intent->refresh()->resolution)->toBeNull();

    $this->post("{$this->url}/{$intent->id}/aplicar", ['unit_id' => $this->other->id])->assertRedirect();
    expect(($this->balance)($this->other))->toBe(-35_000)->and(($this->balance)($this->unit))->toBe(30_000);
});

it('devolverlo se marca, se confirma y no toca el libro', function () {
    $intent = ($this->pay)(35_000);
    $entries = ($this->in)(fn () => LedgerEntry::query()->count());
    $url = "{$this->url}/{$intent->id}";

    ($this->as)($this->admin)->post("{$url}/devuelto", ['refunded_on' => '2026-12-16'])->assertSessionHasErrors('intent');
    $this->post("{$url}/devolver", ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post("{$url}/devolver", ['reason' => 'Pagó de más'])->assertRedirect();
    expect($intent->refresh()->resolution)->toBe(Resolution::Refund);
    ($this->as)($this->ana)->get('/condominio/cobranza/mis-pagos')->assertInertia(fn (Assert $page) => $page->where('intents.0.status_label', 'Por devolver'));

    ($this->as)($this->admin)->post("{$url}/devuelto", ['refunded_on' => '2026-12-17'])->assertSessionHasErrors('refunded_on');
    $this->post("{$url}/devuelto", ['refunded_on' => '2026-12-15'])->assertSessionHasErrors('refunded_on');
    $this->post("{$url}/devuelto", ['refunded_on' => '2026-12-16', 'reference' => 'TR-9'])->assertRedirect();

    expect($intent->refresh()->resolution)->toBe(Resolution::Refunded)
        ->and($intent->resolution_note)->toBe('Pagó de más')
        ->and($intent->refund_reference)->toBe('TR-9')
        ->and(($this->in)(fn () => Payment::query()->count()))->toBe(0)
        ->and(($this->in)(fn () => LedgerEntry::query()->count()))->toBe($entries);
    $this->post("{$url}/aplicar", ['unit_id' => $this->unit->id])->assertForbidden();
    expect(Notification::sent($this->ana, QrPaymentResolved::class)->map(fn (QrPaymentResolved $notice) => $notice->title())->all())
        ->toBe(['te van a devolver un pago', 'te devolvieron un pago']);
});

it('lo marcado para devolver todavía se puede aplicar', function () {
    $intent = ($this->pay)(35_000);
    ($this->as)($this->admin)->post("{$this->url}/{$intent->id}/devolver", ['reason' => 'Pagó de más'])->assertRedirect();
    $this->post("{$this->url}/{$intent->id}/aplicar", ['unit_id' => $this->unit->id])->assertRedirect();

    expect($intent->refresh()->resolution)->toBe(Resolution::Applied)->and($intent->resolution_note)->toBeNull();
});

it('el directorio los ve y no los resuelve; un residente y otro condominio, nada', function () {
    $intent = ($this->pay)(35_000);
    $member = function (Condominium $condominium, CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($condominium, $user, $role);

        return $user;
    };

    ($this->as)($member($this->a, CondominiumRole::Board))->get("{$this->url}/{$intent->id}")->assertInertia(fn (Assert $page) => $page->where('can.resolve', false));
    $this->post("{$this->url}/{$intent->id}/aplicar", ['unit_id' => $this->unit->id])->assertForbidden();
    $this->get("{$this->url}/conciliacion")->assertOk();

    ($this->as)($this->ana)->get($this->url)->assertForbidden();
    $this->get("{$this->url}/{$intent->id}")->assertForbidden();
    $this->get("{$this->url}/conciliacion")->assertForbidden();

    ($this->as)($member($this->b, CondominiumRole::Admin), $this->b)->get("{$this->url}/{$intent->id}")->assertNotFound();
    $this->post("{$this->url}/{$intent->id}/aplicar", ['unit_id' => $this->unit->id])->assertNotFound();
    // No cobra por QR: la pestaña no aparece.
    $this->get('/condominio/cobranza/abonos')->assertInertia(fn (Assert $page) => $page->where('qr_review', null));
});

it('la conciliación pone cada pago en su día de La Paz y las columnas suman lo recibido', function () {
    $review = ($this->pay)(35_000);
    ($this->as)($this->admin)->post("{$this->url}/{$review->id}/devolver", ['reason' => 'Pagó de más']);
    ($this->pay)(31_000);

    $this->travelTo(CarbonImmutable::parse('2026-12-17 09:00', 'America/La_Paz')->utc());
    $cancelled = ($this->in)(fn () => app(StartQrPayment::class)->handle($this->ana->id, $this->unit->id, $this->charge->id));
    ($this->pay)(30_000);
    expect($cancelled->refresh()->status->value)->toBe('cancelled');

    $this->get("{$this->url}/conciliacion")->assertInertia(fn (Assert $page) => $page
        ->where('filters', ['from' => '2026-12-01', 'to' => '2026-12-17'])
        ->where('rows', [
            ['day' => '2026-12-17', 'generated' => 2, 'unpaid' => 1, 'payments' => 1, 'received' => 30_000, 'registered' => 30_000, 'review' => 0, 'to_refund' => 0, 'refunded' => 0],
            ['day' => '2026-12-16', 'generated' => 2, 'unpaid' => 0, 'payments' => 2, 'received' => 66_000, 'registered' => 0, 'review' => 31_000, 'to_refund' => 35_000, 'refunded' => 0],
        ]));
    $this->get("{$this->url}/conciliacion?from=2026-12-17&to=2026-12-17")->assertInertia(fn (Assert $page) => $page->has('rows', 1));

    // Fechas al revés, imposibles o un rango enorme no rompen.
    ($this->in)(function () {
        $filters = fn (array $query) => (new QrDailyReport(Request::create('/', 'GET', $query)))->filters();
        expect($filters(['from' => '2026-12-20', 'to' => '2026-12-10']))->toBe(['from' => '2026-12-10', 'to' => '2026-12-10'])
            ->and($filters(['from' => '2026-02-31', 'to' => 'x']))->toBe(['from' => '2026-12-01', 'to' => '2026-12-17'])
            ->and($filters(['from' => '2000-01-01', 'to' => '2026-12-17']))->toBe(['from' => '2025-12-17', 'to' => '2026-12-17']);
    });
});

it('filtra por estado', function (string $status, int $count) {
    ($this->pay)(35_000);
    ($this->pay)(30_000);

    ($this->as)($this->admin)->get("{$this->url}?status={$status}")->assertInertia(fn (Assert $page) => $page->has('payments.data', $count));
})->with([['review', 1], ['paid', 1], ['refund', 0], ['resolved', 0], ['pending', 0], ['closed', 0], ['all', 2], ['inventado', 1]]);
