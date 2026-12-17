<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Actions\VoidCharge;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\BillingSettings;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Support\DebtStatus;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Enums\UnitType;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * H1 (BIL-11): estado de deudas por vivienda. Meses en mora = períodos con algo vencido; deuda total
 * = todo lo impago; EN MORA si los meses superan la tolerancia del condominio.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->a101, $this->a102, $this->a103, $this->a104] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101', 'aliquot' => '25']),
        Unit::factory()->create(['code' => 'A-102', 'aliquot' => '25']),
        Unit::factory()->create(['code' => 'A-103', 'aliquot' => '25']),
        Unit::factory()->create(['code' => 'A-104', 'aliquot' => '25']),
    ]);
    ($this->inCondo)(fn () => Unit::factory()->create(['code' => 'PISCINA', 'type' => UnitType::Common]));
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
    $this->pay = fn (Unit $unit, int $amount) => ($this->inCondo)(fn () => app(RegisterPayment::class)->handle([
        'unit_id' => $unit->id, 'method' => PaymentMethod::Cash, 'amount' => $amount, 'paid_on' => CarbonImmutable::parse('2026-12-16'),
    ]));
    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
    $this->rows = fn (string $query = '') => (function () use ($query) {
        $rows = [];
        ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/abonos/estado-de-deudas'.$query)->assertOk()
            ->assertInertia(function (Assert $page) use (&$rows) {
                $page->component('condominium/billing/debts/index');
                $rows = $page->toArray()['props']['rows']['data'];
            });

        return $rows;
    })();

    // A-101 no pagó octubre, noviembre ni diciembre (diciembre venció el 10).
    foreach (['2026-10', '2026-11', '2026-12'] as $month) {
        ($this->charge)($this->a101, $month, 30_000);
    }
    // A-102 debe noviembre (vencido) y diciembre lo pagó.
    ($this->charge)($this->a102, '2026-11', 15_000);
    // A-103 debe diciembre de AGUA, que vence el 20: deuda sin mora.
    ($this->charge)($this->a103, '2026-12', 52_000, '2026-12-20', $this->water);
    // A-104 no tiene cargos.
});

it('calcula meses en mora, lo vencido, la deuda total y el estado de cada unidad', function () {
    $rows = collect(($this->rows)())->keyBy('code');

    expect($rows->keys()->all())->toBe(['A-101', 'A-102', 'A-103', 'A-104'])
        ->and($rows['A-101'])->toMatchArray(['months' => 3, 'overdue' => 90_000, 'debt' => 90_000, 'oldest_period' => '2026-10', 'in_arrears' => true])
        ->and($rows['A-102'])->toMatchArray(['months' => 1, 'overdue' => 15_000, 'debt' => 15_000, 'in_arrears' => false])
        ->and($rows['A-103'])->toMatchArray(['months' => 0, 'overdue' => 0, 'debt' => 52_000, 'oldest_period' => null, 'in_arrears' => false])
        ->and($rows['A-104'])->toMatchArray(['months' => 0, 'debt' => 0, 'in_arrears' => false]);
});

it('ordena por meses en mora y deja fuera las unidades que no reciben cargos', function () {
    expect(array_column(($this->rows)(), 'code'))->toBe(['A-101', 'A-102', 'A-103', 'A-104'])
        ->and(array_column(($this->rows)('?sort=debt&direction=desc'), 'code'))->toBe(['A-101', 'A-103', 'A-102', 'A-104'])
        ->and(array_column(($this->rows)('?sort=code&direction=desc'), 'code'))->toBe(['A-104', 'A-103', 'A-102', 'A-101']);
});

it('dos cuentas del mismo mes son un mes en mora; lo cobrado en parte cuenta lo que falta', function () {
    ($this->charge)($this->a102, '2026-11', 4_000, account: $this->water);
    ($this->pay)($this->a102, 10_000);

    $a102 = collect(($this->rows)())->firstWhere('code', 'A-102');

    expect($a102)->toMatchArray(['months' => 1, 'overdue' => 9_000, 'debt' => 9_000]);
});

it('los cargos pagados y los anulados no cuentan', function () {
    ($this->pay)($this->a101, 30_000);
    $december = ($this->inCondo)(fn () => Charge::query()->where('unit_id', $this->a101->id)->where('period', '2026-12-01')->sole());
    ($this->inCondo)(fn () => app(VoidCharge::class)->handle($december, 'Cargado de más'));

    // Octubre quedó pagado, diciembre anulado: queda noviembre.
    expect(collect(($this->rows)())->firstWhere('code', 'A-101'))->toMatchArray(['months' => 1, 'debt' => 30_000, 'oldest_period' => '2026-11']);
});

it('un cargo vence al día siguiente de su vencimiento', function () {
    ($this->charge)($this->a104, '2026-12', 1_000, '2026-12-16');

    expect(collect(($this->rows)())->firstWhere('code', 'A-104'))->toMatchArray(['months' => 0, 'debt' => 1_000]);

    $this->travelTo(CarbonImmutable::parse('2026-12-17 00:30', 'America/La_Paz'));
    expect(collect(($this->rows)())->firstWhere('code', 'A-104'))->toMatchArray(['months' => 1, 'overdue' => 1_000]);
});

it('la tolerancia decide EN MORA o VIGENTE, y se guarda por condominio', function () {
    $accountant = ($this->as)(CondominiumRole::Accountant);

    $accountant->get('/condominio/cobranza/abonos/estado-de-deudas')
        ->assertInertia(fn (Assert $page) => $page->where('tolerance', 1)->where('can.update_tolerance', true));

    $accountant->put('/condominio/cobranza/abonos/estado-de-deudas/tolerancia', ['delinquency_tolerance_months' => 0])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect(collect(($this->rows)())->firstWhere('code', 'A-102')['in_arrears'])->toBeTrue();

    $accountant->put('/condominio/cobranza/abonos/estado-de-deudas/tolerancia', ['delinquency_tolerance_months' => 3]);
    expect(collect(($this->rows)())->firstWhere('code', 'A-101')['in_arrears'])->toBeFalse()
        ->and(($this->inCondo)(fn () => BillingSettings::query()->count()))->toBe(1);

    $accountant->put('/condominio/cobranza/abonos/estado-de-deudas/tolerancia', ['delinquency_tolerance_months' => 13])
        ->assertSessionHasErrors('delinquency_tolerance_months');
    $accountant->put('/condominio/cobranza/abonos/estado-de-deudas/tolerancia', ['delinquency_tolerance_months' => 'dos'])
        ->assertSessionHasErrors('delinquency_tolerance_months');
});

it('filtra por estado, meses en mora, cuenta y búsqueda', function () {
    ($this->inCondo)(fn () => app(AddResident::class)->handle($this->a102, [
        'name' => 'Rosa Quispe', 'email' => 'rosa@demo.test', 'relation' => 'owner', 'is_billing_contact' => true,
    ]));

    expect(array_column(($this->rows)('?status=in_arrears'), 'code'))->toBe(['A-101'])
        ->and(array_column(($this->rows)('?status=current'), 'code'))->toBe(['A-102', 'A-103', 'A-104'])
        ->and(array_column(($this->rows)('?months=0'), 'code'))->toBe(['A-103', 'A-104'])
        ->and(array_column(($this->rows)('?months=1'), 'code'))->toBe(['A-102'])
        ->and(array_column(($this->rows)('?months=3'), 'code'))->toBe(['A-101'])
        ->and(array_column(($this->rows)('?months=9'), 'code'))->toBe(['A-101'])
        ->and(array_column(($this->rows)('?q=quispe'), 'code'))->toBe(['A-102'])
        ->and(collect(($this->rows)('?q=quispe'))->first()['contact'])->toBe('Rosa Quispe');

    // Con una cuenta, solo cuentan sus cargos.
    $water = collect(($this->rows)('?account='.$this->water->id))->keyBy('code');
    expect($water['A-101']['debt'])->toBe(0)
        ->and($water['A-103']['debt'])->toBe(52_000);
});

it('los indicadores son de todas las unidades, no de la página ni del filtro de estado', function () {
    ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/abonos/estado-de-deudas?status=current&per_page=10')
        ->assertInertia(fn (Assert $page) => $page
            ->where('totals', ['units' => 4, 'in_arrears' => 1, 'debt' => 157_000, 'overdue' => 105_000])
            ->where('rows.total', 3)
            ->where('today', '2026-12-16'));
});

it('pagina la lista', function () {
    ($this->inCondo)(function () {
        foreach (range(1, 11) as $i) {
            Unit::factory()->create(['code' => sprintf('B-%03d', $i)]);
        }
    });

    // 15 unidades: A-101…A-104 y B-001…B-011.
    $page2 = ($this->rows)('?per_page=10&page=2&sort=code&direction=asc');

    expect(array_column($page2, 'code'))->toBe(['B-007', 'B-008', 'B-009', 'B-010', 'B-011']);
});

it('directorio ve el estado sin cambiar la tolerancia; guardia y residente no entran', function () {
    $board = ($this->as)(CondominiumRole::Board);
    $board->get('/condominio/cobranza/abonos/estado-de-deudas')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.update_tolerance', false));
    $board->put('/condominio/cobranza/abonos/estado-de-deudas/tolerancia', ['delinquency_tolerance_months' => 0])->assertForbidden();

    ($this->as)(CondominiumRole::Guard)->get('/condominio/cobranza/abonos/estado-de-deudas')->assertForbidden();
    ($this->as)(CondominiumRole::Owner)->get('/condominio/cobranza/abonos/estado-de-deudas')->assertForbidden();
});

it('no mezcla unidades, cargos ni tolerancia de otro condominio', function () {
    $other = Condominium::factory()->create();
    $user = User::factory()->create();
    app(AddMember::class)->handle($other, $user, CondominiumRole::Admin);
    $outsider = $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $other->id]);
    $outsider->put('/condominio/cobranza/abonos/estado-de-deudas/tolerancia', ['delinquency_tolerance_months' => 5]);

    $outsider->get('/condominio/cobranza/abonos/estado-de-deudas')->assertInertia(fn (Assert $page) => $page
        ->has('rows.data', 0)->where('totals.debt', 0)->where('tolerance', 5));
    ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/abonos/estado-de-deudas')
        ->assertInertia(fn (Assert $page) => $page->where('tolerance', 1)->has('rows.data', 4));
});

it('la base acepta tolerancias de 0 a 12 meses', function () {
    ($this->inCondo)(fn () => BillingSettings::query()->create(['delinquency_tolerance_months' => 2]));

    expect(fn () => DB::table('billing_settings')->update(['delinquency_tolerance_months' => 13]))
        ->toThrow(QueryException::class, 'billing_settings_tolerance_check');
});

it('una unidad está en mora solo si supera la tolerancia', function (int $months, int $tolerance, bool $expected) {
    expect(DebtStatus::inArrears($months, $tolerance))->toBe($expected);
})->with([
    [0, 0, false], [1, 0, true], [1, 1, false], [2, 1, true], [3, 3, false], [4, 3, true],
]);
