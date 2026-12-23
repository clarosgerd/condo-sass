<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterExpense;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Actions\VoidExpense;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Fund;
use App\Modules\Billing\Models\FundTransfer;
use App\Modules\Billing\Models\MonthlyReport;
use App\Modules\Billing\Support\FundBalances;
use App\Modules\Billing\Support\Funds;
use App\Modules\Billing\Support\MonthlyReportPdf;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
 * FO1 (FON-01 … FON-05): fondos apartados dentro del saldo del condominio. Se alimentan de lo
 * cobrado de sus cuentas y de lo que se aparta a mano; un egreso puede salir de un fondo.
 */

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->in = fn (Closure $callback) => app(TenantContext::class)->run($this->condominium->id, $callback);

    [$this->unit, $this->expen, $this->reserve, $this->services, $this->garan] = ($this->in)(fn () => [
        Unit::factory()->create(['code' => 'A-101']),
        Account::query()->where('code', 'EXPEN')->sole(),
        Account::factory()->create(['code' => 'FRES', 'name' => 'Fondo de reserva', 'type' => AccountType::Income]),
        Account::factory()->create(['code' => 'SERV', 'name' => 'Servicios básicos', 'type' => AccountType::Expense]),
        Account::factory()->create(['code' => 'GARX', 'name' => 'Garantías', 'type' => AccountType::Custody]),
    ]);

    // Expensa 300 y reserva 50 por mes; cada mes se paga entero el día 5.
    $this->month = function (string $month, bool $pay = true) {
        ($this->in)(function () use ($month, $pay) {
            foreach ([[$this->expen, 30_000], [$this->reserve, 5_000]] as [$account, $amount]) {
                app(CreateCharge::class)->handle($account, [
                    'unit_id' => $this->unit->id, 'concept' => $account->name, 'amount' => $amount,
                    'period' => CarbonImmutable::parse($month.'-01'), 'due_date' => CarbonImmutable::parse($month.'-10'),
                ]);
            }

            if ($pay) {
                app(RegisterPayment::class)->handle(['unit_id' => $this->unit->id, 'method' => PaymentMethod::Cash, 'amount' => 35_000, 'paid_on' => CarbonImmutable::parse($month.'-05')]);
            }
        });
    };
    $this->spend = fn (int $amount, string $on = '2026-12-09', ?int $fund = null) => ($this->in)(fn () => app(RegisterExpense::class)->handle([
        'account_id' => $this->services->id, 'spent_on' => CarbonImmutable::parse($on), 'description' => 'Bomba', 'amount' => $amount, 'method' => ExpenseMethod::Cash, 'fund_id' => $fund,
    ]));
    $this->balance = fn (Fund $fund) => ($this->in)(fn () => FundBalances::current(CarbonImmutable::parse('2026-12-16'))[$fund->id] ?? 0);

    $this->users = [];
    $this->as = function (CondominiumRole $role) {
        if (! isset($this->users[$role->value])) {
            $this->users[$role->value] = User::factory()->create(['name' => 'Rosa Mamani']);
            app(AddMember::class)->handle($this->condominium, $this->users[$role->value], $role);
        }

        return $this->actingAs($this->users[$role->value])->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
    $this->props = function (string $url, string $component, CondominiumRole $role = CondominiumRole::Accountant): array {
        $props = [];
        ($this->as)($role)->get($url)->assertOk()->assertInertia(function (Assert $page) use (&$props, $component) {
            $page->component($component);
            $props = $page->toArray()['props'];
        });

        return $props;
    };
    $this->save = fn (array $data, ?Fund $fund = null) => $fund === null
        ? ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/fondos', $data)
        : ($this->as)(CondominiumRole::Accountant)->put('/condominio/cobranza/fondos/'.$fund->id, $data);
    $this->move = fn (Fund $fund, string $direction, string $amount, string $on = '2026-12-10', string $reason = 'Lo aprobó la asamblea') => ($this->as)(CondominiumRole::Accountant)
        ->post('/condominio/cobranza/fondos/movimientos', ['fund_id' => $fund->id, 'direction' => $direction, 'amount' => $amount, 'transferred_on' => $on, 'reason' => $reason]);
    $this->fund = fn (string $name) => ($this->in)(fn () => Fund::query()->where('name', $name)->sole());

    // El fondo de reserva arranca en octubre con 1000 y lo alimenta la cuenta FRES.
    ($this->month)('2026-10');
    ($this->month)('2026-11');
    ($this->save)(['name' => 'Fondo de reserva', 'target' => '2000', 'opening_balance' => '1000', 'starts_on' => '2026-10-01', 'account_ids' => [$this->reserve->id]])->assertSessionHasNoErrors();
    $this->reserveFund = ($this->fund)('Fondo de reserva');
});

it('entra solo lo cobrado de sus cuentas desde que arranca', function () {
    // Antes de que arrancara no cuenta.
    ($this->in)(fn () => app(RegisterPayment::class)->handle(['unit_id' => $this->unit->id, 'method' => PaymentMethod::Cash, 'amount' => 1, 'paid_on' => CarbonImmutable::parse('2026-09-30')]));

    expect(($this->balance)($this->reserveFund))->toBe(100_000 + 5_000 + 5_000);

    $show = ($this->props)('/condominio/cobranza/fondos/'.$this->reserveFund->id.'?from=2026-10-01&to=2026-11-30', 'condominium/billing/funds/show');
    expect($show['opening'])->toBe(100_000)
        ->and($show['closing'])->toBe(110_000)
        ->and(array_map(fn (array $row) => [$row['date'], $row['kind'], $row['in'], $row['balance']], $show['rows']))->toBe([
            ['2026-10-05', 'payment', 5_000, 105_000],
            ['2026-11-05', 'payment', 5_000, 110_000],
        ])
        ->and($show['rows'][0]['detail'])->toBe('FRES · Fondo de reserva');

    $response = ($this->as)(CondominiumRole::Accountant)->get('/condominio/exportaciones/nueva/billing.fund-movements?format=xlsx&fund='.$this->reserveFund->id.'&from=2026-10-01&to=2026-11-30');
    $labels = array_values(array_filter(array_column(array_slice(IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false), 5), 1)));
    expect($labels[0])->toBe('Saldo al empezar')->and(end($labels))->toBe('Saldo al terminar')->and($labels)->toHaveCount(4);
});

it('sacar una cuenta no cambia lo que ya entró; una cuenta alimenta a un solo fondo', function () {
    ($this->save)(['name' => 'Mantenimiento mayor', 'opening_balance' => '0', 'starts_on' => '2026-12-01', 'account_ids' => [$this->reserve->id]])
        ->assertSessionHasErrors(['account_ids' => '«Fondo de reserva» ya alimenta el fondo «Fondo de reserva».']);
    ($this->save)(['name' => 'Mantenimiento mayor', 'opening_balance' => '0', 'starts_on' => '2026-12-01'])->assertSessionHasNoErrors();
    $maintenance = ($this->fund)('Mantenimiento mayor');

    // La reserva deja de recibir FRES hoy; desde hoy la recibe el de mantenimiento.
    ($this->save)(['name' => 'Fondo de reserva', 'target' => '2000', 'opening_balance' => '1000', 'starts_on' => '2026-10-01', 'account_ids' => []], $this->reserveFund)->assertSessionHasNoErrors();
    ($this->save)(['name' => 'Mantenimiento mayor', 'opening_balance' => '0', 'starts_on' => '2026-12-01', 'account_ids' => [$this->reserve->id]], $maintenance)->assertSessionHasNoErrors();

    ($this->month)('2026-12', pay: false);
    ($this->in)(fn () => app(RegisterPayment::class)->handle(['unit_id' => $this->unit->id, 'method' => PaymentMethod::Cash, 'amount' => 35_000, 'paid_on' => CarbonImmutable::parse('2026-12-16')]));

    expect(($this->balance)($this->reserveFund))->toBe(110_000)
        ->and(($this->balance)($maintenance))->toBe(5_000);

    // Ni las de custodia ni las de egreso alimentan un fondo.
    ($this->save)(['name' => 'Otro', 'opening_balance' => '0', 'starts_on' => '2026-12-01', 'account_ids' => [$this->garan->id]])->assertSessionHasErrors('account_ids');
    ($this->save)(['name' => 'Otro', 'opening_balance' => '0', 'starts_on' => '2026-12-01', 'account_ids' => [$this->services->id]])->assertSessionHasErrors('account_ids');
    ($this->save)(['name' => 'Fondo de reserva', 'opening_balance' => '0', 'starts_on' => '2026-12-01'])->assertSessionHasErrors(['name' => 'Ya hay un fondo con ese nombre.']);
    ($this->save)(['name' => 'Otro', 'opening_balance' => '0', 'starts_on' => '2026-12-17'])->assertSessionHasErrors('starts_on');
});

it('un egreso sale de un fondo sin dejarlo en negativo', function () {
    $expense = ($this->spend)(60_000, fund: $this->reserveFund->id);
    expect($expense->fund_id)->toBe($this->reserveFund->id)
        ->and(($this->balance)($this->reserveFund))->toBe(50_000);

    expect(fn () => ($this->spend)(50_001, fund: $this->reserveFund->id))
        ->toThrow(ValidationException::class, 'El fondo «Fondo de reserva» tiene Bs. 500,00: no alcanza.');
    // Antes de que arranque, tampoco.
    expect(fn () => ($this->spend)(100, '2026-09-20', $this->reserveFund->id))->toThrow(ValidationException::class, 'arranca el 01/10/2026');

    // Anulado, vuelve al fondo.
    ($this->in)(fn () => app(VoidExpense::class)->handle($expense, 'Cargado dos veces.'));
    expect(($this->balance)($this->reserveFund))->toBe(110_000);

    // Desde el detalle se pone o se saca el fondo.
    $other = ($this->spend)(20_000);
    $show = ($this->props)('/condominio/cobranza/egresos/'.$other->id, 'condominium/billing/expenses/show');
    expect($show['expense'])->toMatchArray(['fund_id' => null, 'fund' => null])
        ->and($show['funds'])->toBe([['id' => $this->reserveFund->id, 'name' => 'Fondo de reserva', 'balance' => 110_000, 'starts_on' => '2026-10-01']]);

    ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/fondos/egresos/'.$other->id, ['fund_id' => $this->reserveFund->id])->assertSessionHasNoErrors();
    expect(($this->balance)($this->reserveFund))->toBe(90_000);
    ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/fondos/egresos/'.$other->id, ['fund_id' => null])->assertSessionHasNoErrors();
    expect(($this->in)(fn () => Expense::query()->find($other->id)?->fund_id))->toBeNull();

    // El formulario de egreso ofrece el fondo.
    expect(($this->props)('/condominio/cobranza/egresos/nuevo', 'condominium/billing/expenses/create')['funds'])->toHaveCount(1);
});

it('aparta y devuelve con motivo; devolver no deja el fondo en negativo', function () {
    ($this->move)($this->reserveFund, 'in', '400')->assertSessionHasNoErrors();
    ($this->move)($this->reserveFund, 'out', '1000')->assertSessionHasNoErrors();
    ($this->move)($this->reserveFund, 'out', '600')->assertSessionHasErrors('amount');
    ($this->move)($this->reserveFund, 'in', '10', reason: '')->assertSessionHasErrors('reason');
    ($this->move)($this->reserveFund, 'in', '10', '2026-12-17')->assertSessionHasErrors('transferred_on');

    expect(($this->balance)($this->reserveFund))->toBe(110_000 + 40_000 - 100_000);

    // Anular lo apartado no puede dejarlo en negativo: quedan 500 y se apartaron 400, sí se puede.
    $in = ($this->in)(fn () => FundTransfer::query()->where('direction', 'in')->sole());
    ($this->spend)(20_000, fund: $this->reserveFund->id);
    ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/fondos/movimientos/'.$in->id.'/anular', ['reason' => 'Error'])->assertSessionHasErrors('reason');
    $out = ($this->in)(fn () => FundTransfer::query()->where('direction', 'out')->sole());
    ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/fondos/movimientos/'.$out->id.'/anular', ['reason' => 'No era'])->assertSessionHasNoErrors();
    expect(($this->balance)($this->reserveFund))->toBe(130_000);

    $index = ($this->props)('/condominio/cobranza/fondos', 'condominium/billing/funds/index');
    expect($index['transfers'][0])->toMatchArray(['direction' => 'out', 'void_reason' => 'No era', 'voided_by' => 'Rosa Mamani'])
        ->and($index['funds'][0])->toMatchArray(['name' => 'Fondo de reserva', 'balance' => 130_000, 'target' => 200_000])
        ->and($index['funds'][0]['accounts'])->toBe([['id' => $this->reserve->id, 'label' => 'FRES · Fondo de reserva']]);
});

it('el saldo libre es el saldo del condominio menos los fondos', function () {
    ($this->spend)(10_000);

    // Sin rendiciones: lo cobrado (700) menos lo gastado (100); la reserva tiene 1100.
    expect(($this->in)(fn () => Funds::condominiumBalance(CarbonImmutable::parse('2026-12-16'))))->toBe(60_000);
    $index = ($this->props)('/condominio/cobranza/fondos', 'condominium/billing/funds/index');
    expect($index['summary'])->toBe(['condominium' => 60_000, 'funds' => 110_000, 'free' => -50_000]);

    // Con la primera rendición, desde su saldo inicial.
    ($this->as)(CondominiumRole::Accountant)->put('/condominio/cobranza/rendiciones/2026-10', ['opening_balance' => '1000'])->assertSessionHasNoErrors();
    expect(($this->props)('/condominio/cobranza/fondos', 'condominium/billing/funds/index')['summary'])->toBe(['condominium' => 160_000, 'funds' => 110_000, 'free' => 50_000]);
});

it('la rendición muestra cada fondo y el saldo libre, también a los residentes', function () {
    ($this->move)($this->reserveFund, 'in', '200', '2026-10-20')->assertSessionHasNoErrors();
    ($this->as)(CondominiumRole::Accountant)->put('/condominio/cobranza/rendiciones/2026-10', ['opening_balance' => '1500'])->assertSessionHasNoErrors();
    ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/rendiciones/2026-10/cerrar')->assertSessionHasNoErrors();

    $report = ($this->in)(fn () => MonthlyReport::query()->where('period', '2026-10-01')->sole());
    expect($report->snapshot['funds']['lines'])->toEqual([[
        'name' => 'Fondo de reserva', 'target' => 200_000, 'opening' => 100_000, 'income' => 5_000, 'expenses' => 0, 'transfers' => 20_000, 'closing' => 125_000,
    ]])
        ->and($report->snapshot['funds']['total'])->toBe(125_000)
        ->and($report->snapshot['funds']['free'])->toBe(150_000 + 35_000 - 125_000);

    $residents = ($this->in)(fn () => MonthlyReportPdf::viewData($report, residents: true));
    expect($residents['data']['funds']['total'])->toBe(125_000);

    // Con octubre cerrada: no se mueve el arranque a octubre, ni se aparta en octubre.
    ($this->save)(['name' => 'Fondo de reserva', 'opening_balance' => '900', 'starts_on' => '2026-10-01', 'account_ids' => [$this->reserve->id]], $this->reserveFund)->assertSessionHasErrors('starts_on');
    ($this->move)($this->reserveFund, 'in', '10', '2026-10-25')->assertSessionHasErrors('transferred_on');
    $october = ($this->spend)(100, '2026-11-02', $this->reserveFund->id);
    expect($october->fund_id)->toBe($this->reserveFund->id);
    // Cambiar el nombre o la meta sí se puede.
    ($this->save)(['name' => 'Reserva', 'target' => '3000', 'opening_balance' => '1000', 'starts_on' => '2026-10-01', 'account_ids' => [$this->reserve->id]], $this->reserveFund)->assertSessionHasNoErrors();
});

it('se desactiva solo en cero y deja de recibir de sus cuentas', function () {
    ($this->save)(['name' => 'Fondo de reserva', 'opening_balance' => '1000', 'starts_on' => '2026-10-01', 'is_active' => false], $this->reserveFund)->assertSessionHasErrors('is_active');

    ($this->move)($this->reserveFund, 'out', '1100')->assertSessionHasNoErrors();
    ($this->save)(['name' => 'Fondo de reserva', 'opening_balance' => '1000', 'starts_on' => '2026-10-01', 'is_active' => false, 'account_ids' => [$this->reserve->id]], $this->reserveFund)->assertSessionHasNoErrors();

    ($this->month)('2026-12', pay: false);
    ($this->in)(fn () => app(RegisterPayment::class)->handle(['unit_id' => $this->unit->id, 'method' => PaymentMethod::Cash, 'amount' => 35_000, 'paid_on' => CarbonImmutable::parse('2026-12-16')]));

    expect(($this->balance)($this->reserveFund))->toBe(0)
        ->and(fn () => ($this->spend)(100, fund: $this->reserveFund->id))->toThrow(ValidationException::class, 'Elegí un fondo activo.');
});

it('solo administración, contabilidad y directorio ven los fondos; el directorio no los cambia', function () {
    $board = ($this->props)('/condominio/cobranza/fondos', 'condominium/billing/funds/index', CondominiumRole::Board);
    expect($board['can']['manage'])->toBeFalse();

    ($this->as)(CondominiumRole::Board)->post('/condominio/cobranza/fondos', ['name' => 'Otro', 'opening_balance' => '0', 'starts_on' => '2026-12-01'])->assertForbidden();
    ($this->as)(CondominiumRole::Board)->put('/condominio/cobranza/fondos/'.$this->reserveFund->id, ['name' => 'Otro', 'opening_balance' => '0', 'starts_on' => '2026-12-01'])->assertForbidden();
    ($this->as)(CondominiumRole::Board)->post('/condominio/cobranza/fondos/movimientos', ['fund_id' => $this->reserveFund->id, 'direction' => 'in', 'amount' => '1', 'transferred_on' => '2026-12-01', 'reason' => 'x'])->assertForbidden();

    foreach ([CondominiumRole::Owner, CondominiumRole::Guard] as $role) {
        ($this->as)($role)->get('/condominio/cobranza/fondos')->assertForbidden();
        ($this->as)($role)->get('/condominio/cobranza/fondos/'.$this->reserveFund->id)->assertForbidden();
        ($this->as)($role)->get('/condominio/exportaciones/nueva/billing.fund-movements?format=xlsx&fund='.$this->reserveFund->id)->assertForbidden();
    }

    $other = Condominium::factory()->create();
    $foreign = app(TenantContext::class)->run($other->id, fn () => Fund::query()->create(['name' => 'Ajeno', 'opening_balance' => 0, 'starts_on' => '2026-12-01']));
    ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/fondos/'.$foreign->id)->assertNotFound();
    expect(fn () => ($this->spend)(100, fund: $foreign->id))->toThrow(ValidationException::class, 'Elegí un fondo activo.');
});
