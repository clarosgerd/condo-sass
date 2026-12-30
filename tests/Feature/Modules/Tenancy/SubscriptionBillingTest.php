<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\CreateSubscriptionCharge;
use App\Modules\Tenancy\Actions\GenerateSubscriptionCharges;
use App\Modules\Tenancy\Actions\RegisterSubscriptionPayment;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Enums\SubscriptionPaymentMethod;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\SubscriptionCharge;
use App\Modules\Tenancy\Models\SubscriptionPayment;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Support\SubscriptionAccount;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/*
 * J4 (PLT-04): facturación manual del SaaS a las administradoras. Un cobro por mes, los pagos contra
 * el saldo, y el superadmin ve quién debe y desde cuándo.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-18 10:00', 'America/La_Paz'));
    $this->superadmin = User::factory()->superadmin()->create(['name' => 'Gerd Plataforma']);
    $this->plan = Plan::factory()->create(['name' => 'Hasta 50', 'max_units' => 50, 'monthly_price' => 45_000]);
    $this->andina = Organization::factory()->create(['name' => 'Gestora Andina', 'plan_id' => $this->plan->id]);
    $this->cusi = Organization::factory()->create(['name' => 'Cusi Administraciones', 'plan_id' => $this->plan->id]);
    $condominium = Condominium::factory()->create(['organization_id' => $this->andina->id]);
    app(TenantContext::class)->run($condominium->id, fn () => Unit::factory()->count(3)->create());

    $this->charge = fn (Organization $organization, string $month, int $amount = 45_000, ?string $due = null) => app(CreateSubscriptionCharge::class)->handle($organization, [
        'period' => CarbonImmutable::parse($month.'-01'), 'amount' => $amount, 'due_date' => $due ? CarbonImmutable::parse($due) : null,
    ]);
    $this->pay = fn (Organization $organization, int $amount, string $on = '2026-12-15') => app(RegisterSubscriptionPayment::class)->handle($organization, [
        'amount' => $amount, 'paid_on' => CarbonImmutable::parse($on), 'method' => SubscriptionPaymentMethod::Transfer,
    ]);
});

it('cobra un mes con el plan y las viviendas de ese momento, y vence el 10 del mes siguiente', function () {
    $charge = ($this->charge)($this->andina, '2026-11');

    expect($charge->period->toDateString())->toBe('2026-11-01')
        ->and($charge->due_date->toDateString())->toBe('2026-12-10')
        ->and($charge->plan_name)->toBe('Hasta 50')
        ->and($charge->billable_units)->toBe(3)
        ->and($charge->currency)->toBe('BOB');

    // Cambiar el plan después no cambia lo cobrado.
    $this->plan->update(['name' => 'Hasta 100']);
    expect($charge->refresh()->plan_name)->toBe('Hasta 50');

    expect(Activity::query()->where('subject_type', $charge->getMorphClass())->where('subject_id', $charge->id)->value('condominium_id'))->toBeNull();
});

it('no deja dos cobros vigentes del mismo mes; anulado, se puede volver a cobrar', function () {
    $first = ($this->charge)($this->andina, '2026-12');

    expect(fn () => ($this->charge)($this->andina, '2026-12', 50_000))
        ->toThrow(ValidationException::class, 'Gestora Andina ya tiene el cobro de 12/2026.');
    // En un savepoint: el error no deja abortada la transacción del test.
    expect(fn () => DB::transaction(fn () => DB::table('subscription_charges')->insert([
        'organization_id' => $this->andina->id, 'period' => '2026-12-01', 'billable_units' => 3, 'amount' => 1, 'currency' => 'BOB', 'due_date' => '2027-01-10',
    ])))->toThrow(QueryException::class);

    $this->actingAs($this->superadmin)
        ->post("/plataforma/facturacion/{$this->andina->id}/cobros/{$first->id}/anular", ['reason' => 'Precio equivocado'])
        ->assertRedirect("/plataforma/facturacion/{$this->andina->id}");

    expect($first->refresh()->voided_at)->not->toBeNull()
        ->and($first->voided_by)->toBe($this->superadmin->id)
        ->and($first->void_reason)->toBe('Precio equivocado');

    $second = ($this->charge)($this->andina, '2026-12', 50_000);
    expect($second->amount)->toBe(50_000);
});

it('los pagos cubren los cobros del más viejo al más nuevo; lo impago vencido es la deuda', function () {
    ($this->charge)($this->andina, '2026-10');        // vence 10/11
    ($this->charge)($this->andina, '2026-11');        // vence 10/12
    ($this->charge)($this->andina, '2026-12');        // vence 10/01: todavía no
    ($this->pay)($this->andina, 60_000);              // cubre octubre y 150 de noviembre

    $account = SubscriptionAccount::of([$this->andina->id, $this->cusi->id]);

    expect($account[$this->andina->id])->toBe([
        'billed' => 135_000, 'paid' => 60_000, 'balance' => 75_000, 'overdue' => 30_000, 'overdue_since' => '2026-12-10',
    ])->and($account[$this->cusi->id])->toBe([
        'billed' => 0, 'paid' => 0, 'balance' => 0, 'overdue' => 0, 'overdue_since' => null,
    ]);

    // Pagar de más deja saldo a favor; un pago anulado no cuenta.
    $extra = ($this->pay)($this->andina, 100_000);
    expect(SubscriptionAccount::of([$this->andina->id])[$this->andina->id]['balance'])->toBe(-25_000);
    $extra->update(['voided_at' => now()]);
    expect(SubscriptionAccount::of([$this->andina->id])[$this->andina->id]['balance'])->toBe(75_000);
});

it('generar los cobros del mes salta las que ya lo tienen, las suspendidas y las sin precio', function () {
    $free = Plan::factory()->create(['name' => 'Piloto', 'monthly_price' => null]);
    $piloto = Organization::factory()->create(['name' => 'Bolívar Piloto', 'plan_id' => $free->id]);
    Organization::factory()->suspended()->create(['plan_id' => $this->plan->id]);
    ($this->charge)($this->cusi, '2026-12', 40_000);

    $preview = app(GenerateSubscriptionCharges::class)->handle(CarbonImmutable::parse('2026-12-01'), dryRun: true);
    expect($preview)->toBe(['created' => 1, 'existing' => 1, 'without_price' => ['Bolívar Piloto'], 'demo' => 0])
        ->and(SubscriptionCharge::query()->count())->toBe(1);

    $this->actingAs($this->superadmin)->post('/plataforma/facturacion/generar', ['period' => '2026-12'])
        ->assertRedirect('/plataforma/facturacion')
        ->assertInertiaFlash('toast.message', 'Se generó 1 cobro de 12/2026. Sin precio en su plan (cobrales a mano): Bolívar Piloto.');

    expect(SubscriptionCharge::query()->where('organization_id', $this->andina->id)->sole()->amount)->toBe(45_000)
        ->and(SubscriptionCharge::query()->where('organization_id', $this->cusi->id)->sole()->amount)->toBe(40_000)
        ->and(SubscriptionCharge::query()->where('organization_id', $piloto->id)->exists())->toBeFalse();

    // Repetir no duplica.
    $this->actingAs($this->superadmin)->post('/plataforma/facturacion/generar', ['period' => '2026-12']);
    expect(SubscriptionCharge::query()->count())->toBe(2);
});

it('el resumen muestra quién debe, cuánto está vencido y desde cuándo', function () {
    ($this->charge)($this->andina, '2026-10');
    ($this->charge)($this->andina, '2026-11');
    ($this->charge)($this->cusi, '2026-11');
    ($this->pay)($this->cusi, 45_000);
    ($this->pay)($this->andina, 10_000);

    $this->actingAs($this->superadmin)->get('/plataforma/facturacion')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('platform/subscriptions/index')
            ->has('organizations', 2)
            ->where('organizations.0.name', 'Cusi Administraciones')
            ->where('organizations.0.balance', 'Bs. 0,00')
            ->where('organizations.1.name', 'Gestora Andina')
            ->where('organizations.1.balance', 'Bs. 800,00')
            ->where('organizations.1.overdue', 'Bs. 800,00')
            ->where('organizations.1.overdue_since', '2026-11-10')
            ->where('organizations.1.last_period', '11/2026')
            ->where('organizations.1.units', 3)
            ->where('totals.balance', 'Bs. 800,00')
            ->where('totals.owing', 1)
            ->where('totals.collected_this_month', 'Bs. 550,00'));

    $this->actingAs($this->superadmin)->get('/plataforma/facturacion?owing=1')
        ->assertInertia(fn (Assert $page) => $page->has('organizations', 1)->where('organizations.0.name', 'Gestora Andina'));
});

it('la cuenta de una administradora muestra cobros con su estado y pagos, y registra desde la pantalla', function () {
    $as = $this->actingAs($this->superadmin);

    $as->post("/plataforma/facturacion/{$this->andina->id}/cobros", ['period' => '2026-11', 'amount' => '450,00', 'due_date' => '', 'notes' => ''])
        ->assertSessionHasNoErrors();
    $as->post("/plataforma/facturacion/{$this->andina->id}/cobros", ['period' => '2026-12', 'amount' => '450', 'due_date' => '2027-01-05', 'notes' => 'Con descuento de bienvenida'])
        ->assertSessionHasNoErrors();
    $as->post("/plataforma/facturacion/{$this->andina->id}/pagos", ['amount' => '500', 'paid_on' => '2026-12-12', 'method' => 'qr', 'reference' => ' QR-881 ', 'notes' => ''])
        ->assertSessionHasNoErrors();

    $as->get("/plataforma/facturacion/{$this->andina->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('platform/subscriptions/show')
            ->where('organization.monthly_price', '450.00')
            ->where('organization.units', 3)
            ->where('account.balance', 'Bs. 400,00')
            ->where('account.overdue', 'Bs. 0,00')
            ->where('charges.0.period', '12/2026')
            ->where('charges.0.status', 'partial')
            ->where('charges.0.pending', 'Bs. 400,00')
            ->where('charges.0.due_date', '2027-01-05')
            ->where('charges.0.notes', 'Con descuento de bienvenida')
            ->where('charges.1.status', 'paid')
            ->where('payments.0.method', 'QR')
            ->where('payments.0.reference', 'QR-881')
            ->where('payments.0.recorded_by', 'Gerd Plataforma')
            ->where('defaults.period', '2027-01'));

    expect(SubscriptionPayment::query()->sole()->recorded_by)->toBe($this->superadmin->id);
});

it('valida los formularios', function () {
    $as = $this->actingAs($this->superadmin);

    $as->post("/plataforma/facturacion/{$this->andina->id}/cobros", ['period' => '12/2026', 'amount' => '0'])
        ->assertSessionHasErrors(['period', 'amount']);
    $as->post("/plataforma/facturacion/{$this->andina->id}/pagos", ['amount' => 'mucho', 'paid_on' => '2026-12-25', 'method' => 'cheque'])
        ->assertSessionHasErrors(['amount', 'paid_on', 'method']);

    $payment = ($this->pay)($this->andina, 10_000);
    $as->post("/plataforma/facturacion/{$this->andina->id}/pagos/{$payment->id}/anular", ['reason' => ''])
        ->assertSessionHasErrors('reason');
    // Un pago de otra administradora no se alcanza por la cuenta equivocada.
    $as->post("/plataforma/facturacion/{$this->cusi->id}/pagos/{$payment->id}/anular", ['reason' => 'x'])
        ->assertNotFound();
});

it('solo el superadmin entra; el administrador de un condominio no', function () {
    $condominium = Condominium::factory()->create(['organization_id' => $this->andina->id]);
    $admin = User::factory()->create();
    app(AddMember::class)->handle($condominium, $admin, CondominiumRole::Admin);

    $this->actingAs($admin)->get('/plataforma/facturacion')->assertForbidden();
    $this->actingAs($admin)->get("/plataforma/facturacion/{$this->andina->id}")->assertForbidden();
    $this->actingAs($admin)->post('/plataforma/facturacion/generar', ['period' => '2026-12'])->assertForbidden();
    $this->actingAs($admin)->post("/plataforma/facturacion/{$this->andina->id}/pagos", ['amount' => '1', 'paid_on' => '2026-12-01', 'method' => 'cash'])->assertForbidden();

    expect(SubscriptionPayment::query()->count())->toBe(0);
});
