<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\VoidCharge;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * F5 (BIL-06): resumen de cargos por período y cuenta, con detalle por vivienda.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->a101, $this->a102, $this->a103] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101']),
        Unit::factory()->create(['code' => 'A-102']),
        Unit::factory()->create(['code' => 'A-103']),
    ]);
    [$this->expen, $this->water] = ($this->inCondo)(fn () => [
        Account::query()->where('code', 'EXPEN')->sole(),
        Account::factory()->create(['code' => 'AGUA', 'name' => 'Consumo de agua']),
    ]);

    $this->charge = fn (Unit $unit, Account $account, string $month, int $amount, string $concept = 'Cargo') => ($this->inCondo)(
        fn () => app(CreateCharge::class)->handle($account, [
            'unit_id' => $unit->id, 'concept' => $concept, 'amount' => $amount,
            'period' => CarbonImmutable::parse($month.'-01'), 'due_date' => CarbonImmutable::parse($month.'-10'),
        ]),
    );
    // Hasta G1 no hay abonos: lo cobrado se pone directo, respetando el check de la tabla.
    $this->collect = function (Charge $charge, int $paid): void {
        $status = $paid === 0 ? 'pending' : ($paid < $charge->amount ? 'partial' : 'paid');
        DB::table('charges')->where('id', $charge->id)->update(['paid_amount' => $paid, 'status' => $status]);
    };

    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
});

it('resume por período y cuenta: al día, impagas, por cobrar, cobrado y saldo', function () {
    // Diciembre, EXPEN: A-101 pagó todo, A-102 pagó una parte, A-103 nada.
    ($this->collect)(($this->charge)($this->a101, $this->expen, '2026-12', 50_000), 50_000);
    ($this->collect)(($this->charge)($this->a102, $this->expen, '2026-12', 50_000), 20_000);
    ($this->charge)($this->a103, $this->expen, '2026-12', 50_000);
    // Noviembre, EXPEN: todas al día.
    ($this->collect)(($this->charge)($this->a101, $this->expen, '2026-11', 40_000), 40_000);
    // Diciembre, AGUA: otra fila.
    ($this->charge)($this->a101, $this->water, '2026-12', 8_550);

    ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/cargos/resumen')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/billing/charges/summary')
            ->where('rows.total', 3)
            ->where('years', [2026])
            // Más reciente primero; en el mismo período, por código de cuenta.
            ->where('rows.data.0.period', '2026-12')
            ->where('rows.data.0.account', 'AGUA · Consumo de agua')
            ->where('rows.data.1.period', '2026-12')
            ->where('rows.data.1.account_id', $this->expen->id)
            ->where('rows.data.1.units_up_to_date', 1)
            ->where('rows.data.1.units_unpaid', 2)
            ->where('rows.data.1.total', 150_000)
            ->where('rows.data.1.collected', 70_000)
            ->where('rows.data.1.balance', 80_000)
            ->where('rows.data.2.period', '2026-11')
            ->where('rows.data.2.units_up_to_date', 1)
            ->where('rows.data.2.units_unpaid', 0)
            ->where('rows.data.2.balance', 0));
});

it('suma por vivienda: con dos cargos en el mismo mes, está al día solo si cubrió los dos', function () {
    ($this->collect)(($this->charge)($this->a101, $this->expen, '2026-12', 50_000, 'Expensas'), 50_000);
    ($this->charge)($this->a101, $this->expen, '2026-12', 10_000, 'Multa');

    ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/cargos/resumen')
        ->assertInertia(fn (Assert $page) => $page
            ->where('rows.total', 1)
            ->where('rows.data.0.units_up_to_date', 0)
            ->where('rows.data.0.units_unpaid', 1)
            ->where('rows.data.0.total', 60_000)
            ->where('rows.data.0.collected', 50_000));
});

it('los cargos anulados no cuentan', function () {
    ($this->charge)($this->a101, $this->expen, '2026-12', 50_000);
    $voided = ($this->charge)($this->a102, $this->expen, '2026-12', 50_000);
    ($this->inCondo)(fn () => app(VoidCharge::class)->handle($voided, 'Error de carga', null));
    // Un mes con solo cargos anulados no aparece.
    $onlyVoid = ($this->charge)($this->a101, $this->expen, '2026-10', 50_000);
    ($this->inCondo)(fn () => app(VoidCharge::class)->handle($onlyVoid, 'Error de carga', null));

    ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/cargos/resumen')
        ->assertInertia(fn (Assert $page) => $page
            ->where('rows.total', 1)
            ->where('rows.data.0.units_unpaid', 1)
            ->where('rows.data.0.total', 50_000));
});

it('filtra por año, mes y cuenta', function () {
    ($this->charge)($this->a101, $this->expen, '2026-12', 50_000);
    ($this->charge)($this->a101, $this->expen, '2026-11', 50_000);
    ($this->charge)($this->a101, $this->water, '2026-12', 5_000);
    ($this->charge)($this->a101, $this->expen, '2027-01', 50_000);
    $as = ($this->as)(CondominiumRole::Accountant);
    $rows = fn (string $query) => $as->get('/condominio/cobranza/cargos/resumen?'.$query)
        ->assertOk()->viewData('page')['props']['rows']['data'];

    expect(array_map(fn (array $row) => $row['period'].' '.$row['account'], $rows('year=2026&month=12')))
        ->toBe(['2026-12 AGUA · Consumo de agua', '2026-12 EXPEN · Expensas'])
        ->and(array_column($rows('year=2027'), 'period'))->toBe(['2027-01'])
        ->and(array_column($rows("account={$this->water->id}"), 'period'))->toBe(['2026-12'])
        ->and(count($rows('month=11')))->toBe(1)
        // Un mes fuera de rango se ignora.
        ->and(count($rows('month=13')))->toBe(4)
        ->and(count($rows('q=agua')))->toBe(1);

    $as->get('/condominio/cobranza/cargos/resumen')
        ->assertInertia(fn (Assert $page) => $page->where('years', [2027, 2026]));
});

it('ordena por saldo', function () {
    ($this->charge)($this->a101, $this->expen, '2026-12', 50_000);
    ($this->charge)($this->a101, $this->expen, '2026-11', 90_000);
    ($this->charge)($this->a101, $this->expen, '2026-10', 10_000);

    ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/cargos/resumen?sort=balance&direction=desc')
        ->assertInertia(fn (Assert $page) => $page
            ->where('rows.data.0.period', '2026-11')
            ->where('rows.data.1.period', '2026-12')
            ->where('rows.data.2.period', '2026-10'));
});

it('el detalle muestra lo de cada vivienda en ese período y cuenta', function () {
    ($this->collect)(($this->charge)($this->a102, $this->expen, '2026-12', 50_000), 50_000);
    ($this->collect)(($this->charge)($this->a101, $this->expen, '2026-12', 50_000), 20_000);
    ($this->charge)($this->a101, $this->expen, '2026-12', 10_000, 'Multa');
    // De otro mes y de otra cuenta: no entran.
    ($this->charge)($this->a103, $this->expen, '2026-11', 50_000);
    ($this->charge)($this->a103, $this->water, '2026-12', 5_000);

    ($this->as)(CondominiumRole::Board)->get("/condominio/cobranza/cargos/resumen/{$this->expen->id}/2026-12")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/billing/charges/summary-show')
            ->where('period', '2026-12')
            ->where('account.code', 'EXPEN')
            ->where('totals', ['units_up_to_date' => 1, 'units_unpaid' => 1, 'total' => 110_000, 'collected' => 70_000, 'balance' => 40_000, 'recovered' => 0])
            ->has('units', 2)
            ->where('units.0.unit', 'A-101')
            ->where('units.0.charges_count', 2)
            ->where('units.0.total', 60_000)
            ->where('units.0.collected', 20_000)
            ->where('units.0.balance', 40_000)
            ->where('units.0.up_to_date', false)
            ->where('units.1.unit', 'A-102')
            ->where('units.1.up_to_date', true));
});

it('el detalle rechaza un período inválido', function () {
    $as = ($this->as)(CondominiumRole::Accountant);

    $as->get("/condominio/cobranza/cargos/resumen/{$this->expen->id}/2026-13")->assertNotFound();
    $as->get("/condominio/cobranza/cargos/resumen/{$this->expen->id}/2026-1")->assertNotFound();
    $as->get("/condominio/cobranza/cargos/resumen/{$this->expen->id}/2026-12")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('units', 0)->where('totals.total', 0));
});

it('la base no deja que lo cobrado contradiga el estado del cargo', function (string $status, int $paid) {
    $charge = ($this->charge)($this->a101, $this->expen, '2026-12', 50_000);

    expect(fn () => DB::table('charges')->where('id', $charge->id)->update(['status' => $status, 'paid_amount' => $paid]))
        ->toThrow(QueryException::class);
})->with([
    'pendiente con cobro' => ['pending', 100],
    'parcial sin cobro' => ['partial', 0],
    'parcial por el total' => ['partial', 50_000],
    'pagado de menos' => ['paid', 49_999],
    'cobro mayor al monto' => ['paid', 50_001],
    'cobro negativo' => ['pending', -1],
]);

it('un cargo nuevo nace sin cobro', function () {
    $charge = ($this->charge)($this->a101, $this->expen, '2026-12', 50_000);

    expect($charge->paid_amount)->toBe(0)
        ->and($charge->balance())->toBe(50_000)
        ->and($charge->fresh()?->paid_amount)->toBe(0);
});

it('lo ven quienes ven la cobranza; el resto no', function (CondominiumRole $role, int $status) {
    ($this->as)($role)->get('/condominio/cobranza/cargos/resumen')->assertStatus($status);
    ($this->as)($role)->get("/condominio/cobranza/cargos/resumen/{$this->expen->id}/2026-12")->assertStatus($status);
})->with([
    'administración' => [CondominiumRole::Admin, 200],
    'directorio' => [CondominiumRole::Board, 200],
    'contador' => [CondominiumRole::Accountant, 200],
    'guardia' => [CondominiumRole::Guard, 403],
    'propietario' => [CondominiumRole::Owner, 403],
]);

it('no mezcla cargos de otro condominio', function () {
    ($this->charge)($this->a101, $this->expen, '2026-12', 50_000);
    $other = Condominium::factory()->create();
    app(EnsureSystemAccounts::class)->handle($other->id);
    $otherAccount = $this->tenant->run($other->id, function () {
        $account = Account::query()->sole();
        app(CreateCharge::class)->handle($account, [
            'unit_id' => Unit::factory()->create()->id, 'concept' => 'Ajena', 'amount' => 99_000,
            'period' => CarbonImmutable::parse('2026-12-01'), 'due_date' => CarbonImmutable::parse('2026-12-10'),
        ]);

        return $account;
    });
    $as = ($this->as)(CondominiumRole::Admin);

    $as->get('/condominio/cobranza/cargos/resumen')
        ->assertInertia(fn (Assert $page) => $page->where('rows.total', 1)->where('rows.data.0.total', 50_000));
    $as->get("/condominio/cobranza/cargos/resumen/{$otherAccount->id}/2026-12")->assertNotFound();
});
