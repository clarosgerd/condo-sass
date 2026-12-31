<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\GenerateCharges;
use App\Modules\Billing\Actions\IssueExtraordinaryCharges;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Actions\RegisterRefund;
use App\Modules\Billing\Actions\SaveAccountRate;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Enums\RateMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\GenerateSubscriptionCharges;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\OrganizationManager;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\SubscriptionCharge;
use App\Modules\Tenancy\Models\SubscriptionChargeLine;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Support\UsageRate;
use App\Shared\Platform\UsageBase;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * PL2 (doc 21) y SP2 (doc 22): la plataforma le cobra a la administradora el plan del mes, sus
 * viviendas por el precio por vivienda y un porcentaje de lo que cada condominio recaudó el mes
 * anterior, en un solo cobro con detalle.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-18 10:00', 'America/La_Paz'));
    Notification::fake();
    $this->superadmin = User::factory()->superadmin()->create();
    $this->plan = Plan::factory()->create(['name' => 'Hasta 100', 'max_units' => 100, 'monthly_price' => 45_000]);
    $this->andina = Organization::factory()->create(['name' => 'Gestora Andina', 'plan_id' => $this->plan->id]);
    $this->tenant = app(TenantContext::class);

    // Un condominio: emite su cuota ordinaria de noviembre a cada unidad y todas la pagan el 15.
    $this->condo = function (string $name, int $units, int $amount): Condominium {
        $condominium = Condominium::factory()->create(['organization_id' => $this->andina->id, 'name' => $name, 'timezone' => 'America/La_Paz']);
        app(EnsureSystemAccounts::class)->handle($condominium->id);

        $this->tenant->run($condominium->id, function () use ($units, $amount) {
            Unit::factory()->count($units)->create();
            $expen = Account::query()->where('code', 'EXPEN')->sole();
            app(SaveAccountRate::class)->handle($expen, [
                'effective_from' => CarbonImmutable::parse('2026-11-01'), 'method' => RateMethod::Fixed,
                'amount' => $amount, 'amounts_by_type' => null, 'overrides' => [],
            ]);
            app(GenerateCharges::class)->handle($expen, CarbonImmutable::parse('2026-11-01'));

            foreach (Unit::query()->orderBy('id')->get() as $unit) {
                app(RegisterPayment::class)->handle(['unit_id' => $unit->id, 'method' => PaymentMethod::Cash, 'amount' => $amount, 'paid_on' => CarbonImmutable::parse('2026-11-15')]);
            }
        });

        return $condominium;
    };

    $this->sol = ($this->condo)('Torres del Sol', 4, 35_000);
    $this->luna = ($this->condo)('Altos de la Luna', 2, 19_999);
    $this->generate = fn (string $month = '2026-12') => app(GenerateSubscriptionCharges::class)->handle(CarbonImmutable::parse($month.'-01'));
});

it('SP2: la base es lo recaudado en el mes, en todas las cuentas, sin garantías y menos los reintegros', function () {
    $this->tenant->run($this->sol->id, function () {
        $unit = Unit::query()->orderBy('id')->firstOrFail();
        $pay = fn (int $amount, string $on) => app(RegisterPayment::class)->handle([
            'unit_id' => $unit->id, 'method' => PaymentMethod::Cash, 'amount' => $amount, 'paid_on' => CarbonImmutable::parse($on),
        ]);
        // Una multa pagada cuenta; una garantía pagada no.
        app(CreateCharge::class)->handle(Account::query()->where('code', 'EXPEN')->sole(), [
            'unit_id' => $unit->id, 'concept' => 'Mora', 'amount' => 5_000,
            'period' => CarbonImmutable::parse('2026-11-01'), 'due_date' => CarbonImmutable::parse('2026-11-30'),
        ]);
        $pay(5_000, '2026-11-18');
        $guarantee = Account::factory()->create(['code' => 'GARSAL', 'name' => 'Garantía del salón', 'type' => AccountType::Custody]);
        app(CreateCharge::class)->handle($guarantee, [
            'unit_id' => $unit->id, 'concept' => 'Garantía del salón', 'amount' => 20_000,
            'period' => CarbonImmutable::parse('2026-11-01'), 'due_date' => CarbonImmutable::parse('2026-11-30'),
        ]);
        $pay(20_000, '2026-11-20');
        // Pagó de más y se le devolvió una parte.
        $extra = $pay(10_000, '2026-11-21');
        app(RegisterRefund::class)->handle($extra, ['method' => PaymentMethod::Cash, 'amount' => 4_000, 'refunded_on' => CarbonImmutable::parse('2026-11-25'), 'reason' => 'Pagó de más']);
        // Lo de diciembre es de diciembre.
        $pay(3_000, '2026-12-02');
    });

    expect(app(UsageBase::class)->forPeriod([$this->sol->id, $this->luna->id], CarbonImmutable::parse('2026-11-01')))
        ->toBe([$this->sol->id => ['units' => 4, 'base' => 140_000 + 5_000 + 10_000 - 4_000], $this->luna->id => ['units' => 2, 'base' => 39_998]])
        ->and(app(UsageBase::class)->forPeriod([$this->sol->id, $this->luna->id], CarbonImmutable::parse('2026-12-01')))->toBe([$this->sol->id => ['units' => 1, 'base' => 3_000]])
        ->and(app(UsageBase::class)->forPeriod([$this->sol->id], CarbonImmutable::parse('2026-10-01')))->toBe([]);
});

it('SP2: lo emitido sin cobrar no cuenta', function () {
    $condominium = Condominium::factory()->create(['organization_id' => $this->andina->id, 'name' => 'Sin pagos', 'timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($condominium->id);
    $this->tenant->run($condominium->id, function () {
        Unit::factory()->count(3)->create();
        $expen = Account::query()->where('code', 'EXPEN')->sole();
        app(SaveAccountRate::class)->handle($expen, [
            'effective_from' => CarbonImmutable::parse('2026-11-01'), 'method' => RateMethod::Fixed,
            'amount' => 10_000, 'amounts_by_type' => null, 'overrides' => [],
        ]);
        app(GenerateCharges::class)->handle($expen, CarbonImmutable::parse('2026-11-01'));
    });

    expect(app(UsageBase::class)->forPeriod([$condominium->id], CarbonImmutable::parse('2026-11-01')))->toBe([]);
});

it('PL4: lo pagado de una cuota extraordinaria no entra en la base', function () {
    $this->tenant->run($this->sol->id, function () {
        $units = Unit::query()->orderBy('id')->get();
        $pay = fn (Unit $unit, int $amount, string $on) => app(RegisterPayment::class)->handle([
            'unit_id' => $unit->id, 'method' => PaymentMethod::Cash, 'amount' => $amount, 'paid_on' => CarbonImmutable::parse($on),
        ]);
        // Una multa de diciembre, pagada: cuenta.
        app(CreateCharge::class)->handle(Account::query()->where('code', 'EXPEN')->sole(), [
            'unit_id' => $units[0]->id, 'concept' => 'Mora', 'amount' => 2_000,
            'period' => CarbonImmutable::parse('2026-12-01'), 'due_date' => CarbonImmutable::parse('2026-12-31'),
        ]);
        $pay($units[0], 2_000, '2026-12-03');
        // La pintura, pagada por todas: no cuenta.
        app(IssueExtraordinaryCharges::class)->handle(Account::factory()->create(['code' => 'EXTRA', 'name' => 'Cuotas extraordinarias']), [
            'concept' => 'Pintura del condominio', 'period' => CarbonImmutable::parse('2026-12-01'),
            'due_date' => CarbonImmutable::parse('2027-01-10'), 'method' => RateMethod::Fixed, 'amount' => 120_000,
        ]);
        foreach ($units as $unit) {
            $pay($unit, 120_000, '2026-12-10');
        }
    });

    expect(app(UsageBase::class)->forPeriod([$this->sol->id], CarbonImmutable::parse('2026-12-01')))
        ->toBe([$this->sol->id => ['units' => 4, 'base' => 2_000]]);
});

it('el cobro del mes lleva el plan y el uso del mes anterior por condominio, y suma sus líneas', function () {
    expect(($this->generate)()['created'])->toBe(1);

    $charge = SubscriptionCharge::query()->with('lines')->sole();
    $lines = $charge->lines;

    // 4 × 350 = 1.400 Bs × 3 % = 42 Bs; 2 × 199,99 = 399,98 Bs × 3 % = 11,9994 → 12 Bs.
    expect($lines->map(fn (SubscriptionChargeLine $line) => [$line->kind, $line->description, $line->units, $line->base, $line->rate, $line->amount])->all())->toBe([
        ['plan', 'Plan Hasta 100', null, null, null, 45_000],
        ['usage', 'Recaudado de Altos de la Luna, 11/2026', 2, 39_998, 300, 1_200],
        ['usage', 'Recaudado de Torres del Sol, 11/2026', 4, 140_000, 300, 4_200],
    ])
        ->and($charge->amount)->toBe(50_400)
        ->and($lines->last()->usage_period?->toDateString())->toBe('2026-11-01')
        ->and($lines->last()->source_condominium_id)->toBe($this->sol->id);

    // Repetir no duplica.
    expect(($this->generate)())->toMatchArray(['created' => 0, 'existing' => 1]);
});

it('SP2: suma las viviendas de cada condominio por el precio por vivienda', function () {
    $this->plan->update(['unit_price' => 500]);
    $this->tenant->run($this->sol->id, fn () => Unit::factory()->create(['is_active' => false]));
    ($this->generate)();

    $charge = SubscriptionCharge::query()->with('lines')->sole();
    expect($charge->lines->map(fn (SubscriptionChargeLine $line) => [$line->kind, $line->description, $line->units, $line->base, $line->amount])->all())->toBe([
        ['plan', 'Plan Hasta 100', null, null, 45_000],
        ['units', 'Viviendas de Altos de la Luna', 2, 500, 1_000],
        ['usage', 'Recaudado de Altos de la Luna, 11/2026', 2, 39_998, 1_200],
        ['units', 'Viviendas de Torres del Sol', 4, 500, 2_000],
        ['usage', 'Recaudado de Torres del Sol, 11/2026', 4, 140_000, 4_200],
    ])->and($charge->amount)->toBe(53_400);

    $this->actingAs($this->superadmin)->get("/plataforma/facturacion/{$this->andina->id}")
        ->assertInertia(fn (Assert $page) => $page->where('charges.0.lines.1.detail', '2 viviendas × Bs. 5,00'));
});

it('SP2: el plan Demo no se cobra', function () {
    $this->andina->update(['plan_id' => Plan::query()->where('is_demo', true)->value('id')]);

    expect(($this->generate)())->toMatchArray(['created' => 0, 'demo' => 1, 'without_price' => []])
        ->and(SubscriptionCharge::query()->count())->toBe(0);
});

it('el porcentaje propio de la administradora reemplaza al del plan', function () {
    $this->andina->update(['usage_rate' => 250]);
    ($this->generate)();
    expect(SubscriptionChargeLine::query()->where('kind', 'usage')->orderBy('id')->pluck('amount')->all())->toBe([1_000, 3_500]);

    SubscriptionCharge::query()->delete();
    $this->andina->update(['usage_rate' => 100]);
    ($this->generate)();
    expect(SubscriptionChargeLine::query()->where('kind', 'usage')->orderBy('id')->pluck('amount')->all())->toBe([400, 1_400]);
});

it('SP1: el porcentaje va de 1 % a 3 %, también en la base', function () {
    // Dentro de una transacción propia: un error de Postgres anula la del test.
    expect(fn () => DB::transaction(fn () => $this->andina->update(['usage_rate' => 0])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => $this->plan->update(['usage_rate' => 301])))->toThrow(QueryException::class);

    foreach (['0', '0,5', '3,01', '4', '10'] as $rate) {
        $this->actingAs($this->superadmin)->post('/plataforma/planes', ['name' => "Malo {$rate}", 'usage_rate' => $rate])
            ->assertSessionHasErrors('usage_rate');
    }
    expect(UsageRate::fromInput('3'))->toBe(UsageRate::MAX)->and(UsageRate::fromInput('1'))->toBe(UsageRate::MIN);
});

it('sin precio en el plan se cobra solo el uso; sin precio ni uso, no se cobra', function () {
    $this->plan->update(['monthly_price' => null]);
    ($this->generate)();
    expect(SubscriptionCharge::query()->sole()->amount)->toBe(5_400);

    // Enero cobra el uso de diciembre, en el que no se recaudó nada.
    expect(($this->generate)('2027-01'))->toMatchArray(['created' => 0, 'without_price' => ['Gestora Andina']]);
});

it('el superadmin y la administradora ven el detalle del cobro', function () {
    ($this->generate)();
    $charge = SubscriptionCharge::query()->sole();

    $this->actingAs($this->superadmin)->get("/plataforma/facturacion/{$this->andina->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('charges.0.lines.0', ['description' => 'Plan Hasta 100', 'detail' => null, 'amount' => 'Bs. 450,00'])
            ->where('charges.0.lines.2.detail', '3 % de Bs. 1.400,00 recaudado por 4 viviendas')
            ->where('charges.0.lines.2.amount', 'Bs. 42,00'));

    $manager = User::factory()->create();
    OrganizationManager::query()->create(['organization_id' => $this->andina->id, 'user_id' => $manager->id]);
    $this->actingAs($manager)->get("/mi-administradora/{$this->andina->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('organization.usage_rate', '3 %')
            ->where('charges.0.id', $charge->id)
            ->where('charges.0.lines.1.description', 'Recaudado de Altos de la Luna, 11/2026'));
});

it('el superadmin define el porcentaje en el plan y en la administradora', function () {
    $this->actingAs($this->superadmin)
        ->post('/plataforma/planes', ['name' => 'Grande', 'monthly_price' => '900', 'usage_rate' => '2,5', 'is_active' => '1'])
        ->assertRedirect();
    expect(Plan::query()->where('name', 'Grande')->value('usage_rate'))->toBe(250);

    $this->actingAs($this->superadmin)
        ->post('/plataforma/planes', ['name' => 'Malo', 'usage_rate' => '101'])
        ->assertSessionHasErrors('usage_rate');

    $update = fn (string $rate) => $this->actingAs($this->superadmin)->put("/plataforma/organizaciones/{$this->andina->id}", [
        'name' => 'Gestora Andina', 'country' => 'BO', 'plan_id' => $this->plan->id, 'usage_rate' => $rate,
    ]);
    $update('1.5')->assertRedirect();
    expect($this->andina->refresh()->usage_rate)->toBe(150);
    $update('')->assertRedirect();
    expect($this->andina->refresh()->usage_rate)->toBeNull();

    $this->actingAs($this->superadmin)->get("/plataforma/organizaciones/{$this->andina->id}/editar")
        ->assertInertia(fn (Assert $page) => $page->where('organization.usage_rate_input', '')->where('organization.plan_usage_rate', '3 %'));
});

it('EXPEN nace como cuota ordinaria; una de egreso no la lleva y editar sin la marca no la cambia', function () {
    $condominium = $this->sol;
    $this->tenant->run($condominium->id, function () {
        expect(Account::query()->where('code', 'EXPEN')->value('is_ordinary'))->toBeTrue();
    });

    $admin = User::factory()->create();
    app(AddMember::class)->handle($condominium, $admin, CondominiumRole::Admin);
    $as = $this->actingAs($admin)->withSession([ResolveCondominium::SESSION_KEY => $condominium->id]);

    $as->post('/condominio/cobranza/cuentas', ['code' => 'MANT', 'name' => 'Mantenimiento', 'type' => 'income', 'due_day' => 10, 'is_active' => '1', 'is_ordinary' => '1'])->assertRedirect();
    $as->post('/condominio/cobranza/cuentas', ['code' => 'LUZ', 'name' => 'Luz común', 'type' => 'expense', 'due_day' => 10, 'is_active' => '1', 'is_ordinary' => '1'])->assertRedirect();
    $expen = $this->tenant->run($condominium->id, fn () => Account::query()->where('code', 'EXPEN')->sole());
    $as->put("/condominio/cobranza/cuentas/{$expen->id}", ['name' => 'Expensas', 'due_day' => 15])->assertRedirect();

    $this->tenant->run($condominium->id, function () {
        expect(Account::query()->where('code', 'MANT')->value('is_ordinary'))->toBeTrue()
            ->and(Account::query()->where('code', 'LUZ')->where('type', AccountType::Expense)->value('is_ordinary'))->toBeFalse()
            ->and(Account::query()->where('code', 'EXPEN')->value('is_ordinary'))->toBeTrue();
    });
});

it('redondea el uso al centavo y muestra el porcentaje como se escribe', function (int $base, int $rate, int $expected) {
    expect(UsageRate::apply($base, $rate))->toBe($expected);
})->with([
    [140_000, 300, 4_200],
    [39_998, 300, 1_200],
    [1, 5_000, 1],
    [33, 300, 1],
]);

it('lee y escribe el porcentaje', function () {
    expect(UsageRate::fromInput('3'))->toBe(300)
        ->and(UsageRate::fromInput('2,5'))->toBe(250)
        ->and(UsageRate::fromInput('0.75'))->toBe(75)
        ->and(UsageRate::toInput(300))->toBe('3')
        ->and(UsageRate::toInput(250))->toBe('2.5')
        ->and(UsageRate::toInput(1000))->toBe('10')
        ->and(UsageRate::label(250))->toBe('2,5 %')
        ->and(UsageRate::label(0))->toBe('0 %');
});
