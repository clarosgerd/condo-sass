<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Support\DebtStatus;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * H3 (BIL-13): indicadores de cobranza. Criterio de terminado: los mismos números que los listados
 * (resumen de cargos y estado de deudas).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->a101, $this->a102, $this->a103, $this->a104, $this->a105] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101', 'aliquot' => '20']),
        Unit::factory()->create(['code' => 'A-102', 'aliquot' => '20']),
        Unit::factory()->create(['code' => 'A-103', 'aliquot' => '20']),
        Unit::factory()->create(['code' => 'A-104', 'aliquot' => '20']),
        Unit::factory()->create(['code' => 'A-105', 'aliquot' => '20']),
    ]);
    [$this->expen, $this->water] = ($this->inCondo)(fn () => [
        Account::query()->where('code', 'EXPEN')->sole(),
        Account::factory()->create(['code' => 'AGUA', 'name' => 'Consumo de agua']),
    ]);

    $this->charge = fn (Unit $unit, string $month, int $amount, ?string $due = null, ?Account $account = null) => ($this->inCondo)(
        fn () => app(CreateCharge::class)->handle($account ?? $this->expen, [
            'unit_id' => $unit->id, 'concept' => 'Cargo '.$month, 'amount' => $amount,
            'period' => CarbonImmutable::parse($month.'-01'), 'due_date' => CarbonImmutable::parse($due ?? $month.'-10'),
        ]),
    );
    $this->pay = fn (Unit $unit, int $amount, string $paidOn) => ($this->inCondo)(fn () => app(RegisterPayment::class)->handle([
        'unit_id' => $unit->id, 'method' => PaymentMethod::Cash, 'amount' => $amount, 'paid_on' => CarbonImmutable::parse($paidOn),
    ]));
    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
    $this->props = fn (string $url, string $component) => (function () use ($url, $component) {
        $props = [];
        ($this->as)(CondominiumRole::Accountant)->get($url)->assertOk()
            ->assertInertia(function (Assert $page) use (&$props, $component) {
                $page->component($component);
                $props = $page->toArray()['props'];
            });

        return $props;
    })();
    $this->indicators = fn (string $query = '') => ($this->props)('/condominio/cobranza/indicadores'.$query, 'condominium/billing/indicators');

    // A-101 no pagó octubre, noviembre ni diciembre.
    foreach (['2026-10', '2026-11', '2026-12'] as $month) {
        ($this->charge)($this->a101, $month, 30_000);
    }
    // A-102 pagó una parte de noviembre después del vencimiento: eso es recuperación.
    ($this->charge)($this->a102, '2026-11', 30_000);
    ($this->pay)($this->a102, 10_000, '2026-11-20');
    // A-103 tenía saldo a favor antes del vencimiento: cobrado, pero no recuperado.
    ($this->pay)($this->a103, 30_000, '2026-11-05');
    ($this->charge)($this->a103, '2026-11', 30_000);
    // A-104: agosto, pagado en parte el mismo día del vencimiento (a tiempo), y agua por vencer.
    ($this->charge)($this->a104, '2026-08', 20_000);
    ($this->pay)($this->a104, 5_000, '2026-08-10');
    ($this->charge)($this->a104, '2026-12', 5_000, '2026-12-20', $this->water);
    // A-105 dejó de recibir cargos con deuda: el resumen la cuenta, el estado de deudas no.
    ($this->charge)($this->a105, '2026-11', 30_000);
    ($this->inCondo)(fn () => $this->a105->forceFill(['is_active' => false])->save());
});

it('la recuperación de mora es lo cobrado después del vencimiento', function () {
    $rows = collect(($this->props)('/condominio/cobranza/cargos/resumen', 'condominium/billing/charges/summary')['rows']['data'])
        ->mapWithKeys(fn (array $row) => [$row['period'].' '.explode(' ', $row['account'])[0] => $row['recovered']]);

    expect($rows->all())->toEqual([
        '2026-12 EXPEN' => 0,
        '2026-12 AGUA' => 0,
        '2026-11 EXPEN' => 10_000,
        '2026-10 EXPEN' => 0,
        '2026-08 EXPEN' => 0,
    ]);

    $show = ($this->props)('/condominio/cobranza/cargos/resumen/'.$this->expen->id.'/2026-11', 'condominium/billing/charges/summary-show');
    expect($show['totals']['recovered'])->toBe(10_000)
        ->and(collect($show['units'])->firstWhere('unit', 'A-102')['recovered'])->toBe(10_000);
});

it('los indicadores del período suman lo mismo que el resumen de cargos', function (Closure $query) {
    $query = $query($this);
    $rows = collect(($this->props)('/condominio/cobranza/cargos/resumen'.$query, 'condominium/billing/charges/summary')['rows']['data']);
    $period = ($this->indicators)($query)['period'];

    expect($period)->toMatchArray([
        'total' => $rows->sum('total'),
        'collected' => $rows->sum('collected'),
        'balance' => $rows->sum('balance'),
        'recovered' => $rows->sum('recovered'),
    ]);

    // Con un mes y una cuenta es una sola fila: las impagas son las de esa fila.
    if ($rows->count() === 1) {
        expect($period['units_unpaid'])->toBe($rows->first()['units_unpaid'])
            ->and($period['units'])->toBe($rows->first()['units_up_to_date'] + $rows->first()['units_unpaid']);
    }
})->with([
    'todo' => [fn () => ''],
    'un año' => [fn () => '?year=2026'],
    'un mes' => [fn () => '?month=11'],
    'un mes y una cuenta' => [fn ($test) => '?year=2026&month=11&account='.$test->expen->id],
    'otra cuenta' => [fn ($test) => '?account='.$test->water->id],
]);

it('cuenta cada vivienda impaga una vez, aunque deba varios períodos', function () {
    expect(($this->indicators)()['period'])->toBe([
        'units' => 5,
        'units_unpaid' => 4,
        'total' => 205_000,
        'collected' => 45_000,
        'balance' => 160_000,
        'recovered' => 10_000,
    ]);
});

it('la deuda de hoy es la del estado de deudas, y la antigüedad suma la deuda total', function (Closure $query) {
    $query = $query($this);
    $debts = ($this->props)('/condominio/cobranza/abonos/estado-de-deudas'.$query, 'condominium/billing/debts/index')['totals'];
    $indicators = ($this->indicators)($query);

    expect($indicators['debts'])->toBe($debts)
        ->and(array_sum(array_column($indicators['aging'], 'amount')))->toBe($debts['debt']);
})->with([
    'todas las cuentas' => [fn () => ''],
    'una cuenta' => [fn ($test) => '?account='.$test->expen->id],
]);

it('reparte la deuda por días desde el vencimiento', function () {
    $aging = collect(($this->indicators)()['aging'])->keyBy('key')->map(fn (array $bucket) => [$bucket['amount'], $bucket['units']]);

    expect($aging->all())->toBe([
        'not_due' => [5_000, 1],    // agua de A-104, vence el 20
        'd30' => [30_000, 1],       // diciembre de A-101, 6 días
        'd60' => [50_000, 2],       // noviembre de A-101 y lo que falta de A-102, 36 días
        'd90' => [30_000, 1],       // octubre de A-101, 67 días
        'd90_plus' => [15_000, 1],  // agosto de A-104, 128 días
    ]);
});

it('los tramos cortan en 30, 60 y 90 días', function (string $due, string $bucket) {
    $unit = ($this->inCondo)(fn () => Unit::factory()->create(['code' => 'B-201']));
    ($this->charge)($unit, '2026-01', 100, $due, $this->water);

    $aging = ($this->inCondo)(fn () => DebtStatus::aging(CarbonImmutable::parse('2026-12-16'), [$unit->id]));

    expect(collect($aging)->firstWhere('amount', 100)['key'])->toBe($bucket);
})->with([
    'vence hoy' => ['2026-12-16', 'not_due'],
    'ayer' => ['2026-12-15', 'd30'],
    '30 días' => ['2026-11-16', 'd30'],
    '31 días' => ['2026-11-15', 'd60'],
    '60 días' => ['2026-10-17', 'd60'],
    '61 días' => ['2026-10-16', 'd90'],
    '90 días' => ['2026-09-17', 'd90'],
    '91 días' => ['2026-09-16', 'd90_plus'],
]);

it('ignora filtros que no existen', function () {
    $indicators = ($this->indicators)('?year=1999&month=13&account=999999');

    expect($indicators['filters'])->toBe(['year' => null, 'month' => null, 'account' => null])
        ->and($indicators['period']['total'])->toBe(205_000);
});

it('directorio ve los indicadores; guardia y propietario no entran', function () {
    ($this->as)(CondominiumRole::Board)->get('/condominio/cobranza/indicadores')->assertOk();
    ($this->as)(CondominiumRole::Guard)->get('/condominio/cobranza/indicadores')->assertForbidden();
    ($this->as)(CondominiumRole::Owner)->get('/condominio/cobranza/indicadores')->assertForbidden();
});

it('no mezcla números de otro condominio', function () {
    $other = Condominium::factory()->create();
    app(EnsureSystemAccounts::class)->handle($other->id);
    $this->tenant->run($other->id, function () {
        $unit = Unit::factory()->create(['code' => 'A-101']);
        app(CreateCharge::class)->handle(Account::query()->where('code', 'EXPEN')->sole(), [
            'unit_id' => $unit->id, 'concept' => 'Otro', 'amount' => 99_900,
            'period' => CarbonImmutable::parse('2026-11-01'), 'due_date' => CarbonImmutable::parse('2026-11-10'),
        ]);
        app(RegisterPayment::class)->handle([
            'unit_id' => $unit->id, 'method' => PaymentMethod::Cash, 'amount' => 50_000, 'paid_on' => CarbonImmutable::parse('2026-12-01'),
        ]);
    });

    $indicators = ($this->indicators)();

    expect($indicators['period']['total'])->toBe(205_000)
        ->and($indicators['period']['recovered'])->toBe(10_000)
        ->and($indicators['debts']['units'])->toBe(4);
});
