<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterExpense;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Actions\RegisterRefund;
use App\Modules\Billing\Actions\SaveBankAccount;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Enums\TreasuryKind;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\MonthlyReport;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Models\TreasuryTransfer;
use App\Modules\Billing\Support\MonthlyReportPdf;
use App\Modules\Billing\Support\Treasuries;
use App\Modules\Billing\Support\TreasuryBalances;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
 * CJ1 (CAJ-01 … CAJ-04): cada abono, egreso y reintegro dice por qué caja pasó; el saldo de cada
 * caja desde su saldo inicial, los traspasos entre cajas y el detalle por caja en la rendición.
 */

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->in = fn (Closure $callback) => app(TenantContext::class)->run($this->condominium->id, $callback);

    [$this->unit, $this->expen, $this->services] = ($this->in)(fn () => [
        Unit::factory()->create(['code' => 'A-101']),
        Account::query()->where('code', 'EXPEN')->sole(),
        Account::factory()->create(['code' => 'SERV', 'name' => 'Servicios básicos', 'type' => AccountType::Expense]),
    ]);
    $this->bank = ($this->in)(fn () => app(SaveBankAccount::class)->handle([
        'bank_name' => 'BNB', 'account_type' => null, 'account_number' => '300', 'holder_name' => 'Condominio', 'holder_document' => null, 'instructions' => null,
    ]));
    [$this->cash, $this->collection] = ($this->in)(fn () => [
        Treasuries::cash(),
        Treasury::query()->where('bank_account_id', $this->bank->id)->sole(),
    ]);
    ($this->in)(fn () => app(CreateCharge::class)->handle($this->expen, [
        'unit_id' => $this->unit->id, 'concept' => 'Expensa', 'amount' => 50_000,
        'period' => CarbonImmutable::parse('2026-10-01'), 'due_date' => CarbonImmutable::parse('2026-10-10'),
    ]));

    $this->pay = fn (PaymentMethod $method, int $amount, string $on = '2026-10-05', ?int $treasury = null) => ($this->in)(
        fn () => app(RegisterPayment::class)->handle(['unit_id' => $this->unit->id, 'method' => $method, 'amount' => $amount, 'paid_on' => CarbonImmutable::parse($on), 'treasury_id' => $treasury]),
    );
    $this->spend = fn (ExpenseMethod $method, int $amount, string $on = '2026-10-09', ?int $treasury = null) => ($this->in)(
        fn () => app(RegisterExpense::class)->handle([
            'account_id' => $this->services->id, 'spent_on' => CarbonImmutable::parse($on), 'description' => 'Luz', 'amount' => $amount, 'method' => $method, 'treasury_id' => $treasury,
        ]),
    );
    $this->balances = fn () => ($this->in)(fn () => TreasuryBalances::current(CarbonImmutable::parse('2026-12-16')));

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
    $this->opening = fn (Treasury $treasury, string $amount, string $on = '2026-10-01') => ($this->as)(CondominiumRole::Accountant)
        ->put('/condominio/cobranza/cajas/'.$treasury->id, ['opening_balance' => $amount, 'opening_on' => $on]);
    $this->transfer = fn (array $overrides = []) => ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/cajas/traspasos', [
        'from_treasury_id' => $this->cash->id, 'to_treasury_id' => $this->collection->id, 'amount' => '200', 'transferred_on' => '2026-10-20', 'reference' => 'Boleta 77', ...$overrides,
    ]);
    $this->closeOctober = function () {
        ($this->as)(CondominiumRole::Accountant)->put('/condominio/cobranza/rendiciones/2026-10', ['opening_balance' => '1000'])->assertSessionHasNoErrors();
        ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/rendiciones/2026-10/cerrar')->assertSessionHasNoErrors();
    };
});

it('propone la caja según la forma de pago y respeta la que se elige', function () {
    $cash = ($this->pay)(PaymentMethod::Cash, 10_000);
    $transfer = ($this->pay)(PaymentMethod::Transfer, 10_000);
    $chosen = ($this->pay)(PaymentMethod::Transfer, 60_000, treasury: $this->cash->id);
    $expense = ($this->spend)(ExpenseMethod::Transfer, 5_000);

    expect($cash->treasury_id)->toBe($this->cash->id)
        ->and($transfer->treasury_id)->toBe($this->collection->id)
        ->and($chosen->treasury_id)->toBe($this->cash->id)
        ->and($expense->treasury_id)->toBe($this->collection->id);

    // El reintegro también: en efectivo sale de la caja de efectivo.
    $refund = ($this->in)(fn () => app(RegisterRefund::class)->handle($chosen->fresh(), [
        'method' => PaymentMethod::Cash, 'amount' => 1_000, 'refunded_on' => CarbonImmutable::parse('2026-12-16'), 'reason' => 'Pagó de más',
    ]));
    expect($refund->treasury_id)->toBe($this->cash->id);

    // Los formularios reciben las cajas y la propuesta por forma de pago.
    $props = ($this->props)('/condominio/cobranza/abonos/registrar', 'condominium/billing/payments/create');
    expect($props['treasuries']['proposed'])->toBe(['cash' => $this->cash->id, 'other' => $this->collection->id])
        ->and(array_column($props['treasuries']['options'], 'name'))->toBe(['Caja de efectivo', 'BNB · cuenta de cobro']);
});

it('sin cuenta bancaria, lo que no es efectivo va a una cuenta genérica que después es la de cobro', function () {
    $other = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($other->id);
    $in = fn (Closure $callback) => app(TenantContext::class)->run($other->id, $callback);
    $unit = $in(fn () => Unit::factory()->create(['code' => 'B-1']));

    $payment = $in(fn () => app(RegisterPayment::class)->handle(['unit_id' => $unit->id, 'method' => PaymentMethod::Transfer, 'amount' => 10_000, 'paid_on' => CarbonImmutable::parse('2026-12-05')]));
    $generic = $in(fn () => Treasury::query()->findOrFail($payment->treasury_id));
    expect($generic->only(['kind', 'name', 'bank_account_id']))->toEqual(['kind' => TreasuryKind::Bank, 'name' => 'Cuenta bancaria', 'bank_account_id' => null]);

    $bank = $in(fn () => app(SaveBankAccount::class)->handle([
        'bank_name' => 'BNB', 'account_type' => null, 'account_number' => '9', 'holder_name' => 'Condominio', 'holder_document' => null, 'instructions' => null,
    ]));
    expect($in(fn () => Treasury::query()->where('kind', 'bank')->get(['id', 'name', 'bank_account_id'])->toArray()))
        ->toBe([['id' => $generic->id, 'name' => 'BNB · cuenta de cobro', 'bank_account_id' => $bank->id]]);
});

it('no acepta una caja desactivada ni de otro condominio', function () {
    ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/cajas', ['name' => 'Caja de ahorro'])->assertSessionHasNoErrors();
    $savings = ($this->in)(fn () => Treasury::query()->where('name', 'Caja de ahorro')->sole());
    ($this->as)(CondominiumRole::Accountant)->put('/condominio/cobranza/cajas/'.$savings->id, ['name' => 'Caja de ahorro', 'is_active' => false])->assertSessionHasNoErrors();

    $other = Condominium::factory()->create();
    $foreign = app(TenantContext::class)->run($other->id, fn () => Treasury::query()->create(['kind' => 'bank', 'name' => 'Ajena', 'is_active' => true]));

    expect(fn () => ($this->pay)(PaymentMethod::Transfer, 10_000, treasury: $savings->id))->toThrow(ValidationException::class)
        ->and(fn () => ($this->pay)(PaymentMethod::Transfer, 10_000, treasury: $foreign->id))->toThrow(ValidationException::class);
});

it('calcula el saldo de cada caja desde su saldo inicial, con los traspasos', function () {
    ($this->pay)(PaymentMethod::Cash, 30_000);
    ($this->pay)(PaymentMethod::Transfer, 20_000, '2026-10-06');
    ($this->spend)(ExpenseMethod::Cash, 5_000);
    ($this->spend)(ExpenseMethod::Transfer, 10_000);
    // Antes del saldo inicial: no cuenta para la caja.
    ($this->pay)(PaymentMethod::Cash, 99_000, '2026-09-30');

    ($this->opening)($this->cash, '100')->assertSessionHasNoErrors();
    ($this->opening)($this->collection, '1000')->assertSessionHasNoErrors();
    ($this->transfer)()->assertSessionHasNoErrors();
    // Un traspaso anulado no mueve nada.
    ($this->transfer)(['amount' => '50', 'reference' => null])->assertSessionHasNoErrors();
    $voided = ($this->in)(fn () => TreasuryTransfer::query()->where('amount', 5_000)->sole());
    ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/cajas/traspasos/'.$voided->id.'/anular', ['reason' => 'Era otra boleta.'])->assertSessionHasNoErrors();

    expect(($this->balances)())->toBe([
        $this->cash->id => 10_000 + 30_000 - 5_000 - 20_000,
        $this->collection->id => 100_000 + 20_000 - 10_000 + 20_000,
    ]);

    $index = ($this->props)('/condominio/cobranza/cajas', 'condominium/billing/treasuries/index');
    expect(collect($index['treasuries'])->pluck('balance', 'name')->all())->toBe(['Caja de efectivo' => 15_000, 'BNB · cuenta de cobro' => 130_000])
        ->and($index['transfers'][0])->toMatchArray(['amount' => 5_000, 'void_reason' => 'Era otra boleta.', 'voided_by' => 'Rosa Mamani'])
        ->and($index['can']['manage'])->toBeTrue();

    // El libro de la cuenta de cobro, con el saldo después de cada movimiento.
    $show = ($this->props)('/condominio/cobranza/cajas/'.$this->collection->id.'?from=2026-10-01&to=2026-10-31', 'condominium/billing/treasuries/show');
    expect($show['opening'])->toBe(100_000)
        ->and($show['closing'])->toBe(130_000)
        ->and(array_map(fn (array $row) => [$row['kind'], $row['in'], $row['out'], $row['balance']], $show['rows']))->toBe([
            ['payment', 20_000, 0, 120_000],
            ['expense', 0, 10_000, 110_000],
            ['transfer', 20_000, 0, 130_000],
        ])
        ->and($show['rows'][2])->toMatchArray(['label' => 'Traspaso desde Caja de efectivo', 'detail' => 'Boleta 77']);

    // Y en Excel.
    $response = ($this->as)(CondominiumRole::Accountant)->get('/condominio/exportaciones/nueva/billing.treasury-movements?format=xlsx&treasury='.$this->collection->id.'&from=2026-10-01&to=2026-10-31');
    $rows = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false);
    $labels = array_values(array_filter(array_column(array_slice($rows, 5), 1)));
    expect($labels[0])->toBe('Saldo al empezar')
        ->and(end($labels))->toBe('Saldo al terminar')
        ->and($labels)->toContain('Traspaso desde Caja de efectivo');
});

it('valida el traspaso y guarda su comprobante', function () {
    ($this->transfer)(['to_treasury_id' => $this->cash->id])->assertSessionHasErrors('to_treasury_id');
    ($this->transfer)(['amount' => '0'])->assertSessionHasErrors('amount');
    ($this->transfer)(['transferred_on' => '2026-12-17'])->assertSessionHasErrors('transferred_on');

    ($this->transfer)(['receipt' => UploadedFile::fake()->create('boleta.pdf', 50, 'application/pdf')])->assertSessionHasNoErrors();
    $transfer = ($this->in)(fn () => TreasuryTransfer::query()->sole());

    ($this->as)(CondominiumRole::Board)->get('/condominio/cobranza/cajas/traspasos/'.$transfer->id.'/comprobante')->assertOk()->assertDownload('boleta.pdf');

    ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/cajas/traspasos/'.$transfer->id.'/anular', ['reason' => ''])->assertSessionHasErrors('reason');
    ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/cajas/traspasos/'.$transfer->id.'/anular', ['reason' => 'Duplicado'])->assertSessionHasNoErrors();
    ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/cajas/traspasos/'.$transfer->id.'/anular', ['reason' => 'Otra vez'])->assertForbidden();
});

it('con el mes cerrado no deja traspasar, anular, cambiar de caja ni mover el saldo inicial', function () {
    $payment = ($this->pay)(PaymentMethod::Cash, 30_000);
    ($this->opening)($this->cash, '100')->assertSessionHasNoErrors();
    ($this->transfer)()->assertSessionHasNoErrors();
    $transfer = ($this->in)(fn () => TreasuryTransfer::query()->sole());
    ($this->closeOctober)();

    ($this->transfer)(['transferred_on' => '2026-10-25'])->assertSessionHasErrors('transferred_on');
    ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/cajas/traspasos/'.$transfer->id.'/anular', ['reason' => 'Error'])->assertSessionHasErrors('reason');
    ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/cajas/mover', ['kind' => 'payment', 'id' => $payment->id, 'treasury_id' => $this->collection->id])
        ->assertSessionHasErrors('treasury_id');
    // Ni a una fecha de un mes cerrado, ni desde una.
    ($this->opening)($this->collection, '500', '2026-10-15')->assertSessionHasErrors('opening_on');
    ($this->opening)($this->cash, '150', '2026-11-01')->assertSessionHasErrors('opening_on');
    // Guardar sin cambiar el saldo inicial (por ejemplo, el nombre) sí se puede.
    ($this->as)(CondominiumRole::Accountant)->put('/condominio/cobranza/cajas/'.$this->cash->id, ['name' => 'Caja chica', 'opening_balance' => '100', 'opening_on' => '2026-10-01'])
        ->assertSessionHasNoErrors();

    // En un mes abierto, sí.
    ($this->transfer)(['transferred_on' => '2026-11-03'])->assertSessionHasNoErrors();
    expect(($this->in)(fn () => Payment::query()->find($payment->id)?->treasury_id))->toBe($this->cash->id);
});

it('cambia la caja de un abono, un egreso o un reintegro', function () {
    $payment = ($this->pay)(PaymentMethod::Transfer, 60_000, '2026-12-05');
    $expense = ($this->spend)(ExpenseMethod::Transfer, 5_000, '2026-12-09');

    $show = ($this->props)('/condominio/cobranza/abonos/'.$payment->id, 'condominium/billing/payments/show');
    expect($show['payment'])->toMatchArray(['treasury_id' => $this->collection->id, 'treasury' => 'BNB · cuenta de cobro'])
        ->and($show['can']['move'])->toBeTrue();

    ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/cajas/mover', ['kind' => 'payment', 'id' => $payment->id, 'treasury_id' => $this->cash->id])->assertSessionHasNoErrors();
    ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/cajas/mover', ['kind' => 'expense', 'id' => $expense->id, 'treasury_id' => $this->cash->id])->assertSessionHasNoErrors();
    ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/cajas/mover', ['kind' => 'expense', 'id' => 999_999, 'treasury_id' => $this->cash->id])->assertSessionHasErrors('treasury_id');

    expect(($this->in)(fn () => [Payment::query()->find($payment->id)?->treasury_id, Expense::query()->find($expense->id)?->treasury_id]))
        ->toBe([$this->cash->id, $this->cash->id]);

    // El directorio lo ve, pero no lo cambia.
    expect(($this->props)('/condominio/cobranza/abonos/'.$payment->id, 'condominium/billing/payments/show', CondominiumRole::Board)['can']['move'])->toBeFalse();
    ($this->as)(CondominiumRole::Board)->post('/condominio/cobranza/cajas/mover', ['kind' => 'payment', 'id' => $payment->id, 'treasury_id' => $this->collection->id])->assertForbidden();
});

it('desactiva una cuenta solo en cero; la de efectivo y la de cobro no se desactivan', function () {
    ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/cajas', ['name' => 'Caja de ahorro', 'opening_balance' => '50', 'opening_on' => '2026-12-01'])->assertSessionHasNoErrors();
    $savings = ($this->in)(fn () => Treasury::query()->where('name', 'Caja de ahorro')->sole());
    $update = fn (Treasury $treasury, array $data) => ($this->as)(CondominiumRole::Accountant)->put('/condominio/cobranza/cajas/'.$treasury->id, $data);

    $update($savings, ['name' => 'Caja de ahorro', 'is_active' => false, 'opening_balance' => '50', 'opening_on' => '2026-12-01'])->assertSessionHasErrors('is_active');
    $update($this->cash, ['name' => 'Caja de efectivo', 'is_active' => false])->assertSessionHasErrors('is_active');
    $update($this->collection, ['is_active' => false])->assertSessionHasErrors('is_active');
    $update($savings, ['name' => 'Caja de ahorro', 'opening_balance' => '50', 'opening_on' => '2026-12-17'])->assertSessionHasErrors('opening_on');

    ($this->transfer)(['from_treasury_id' => $savings->id, 'amount' => '50', 'transferred_on' => '2026-12-10'])->assertSessionHasNoErrors();
    $update($savings, ['name' => 'Caja de ahorro', 'is_active' => false, 'opening_balance' => '50', 'opening_on' => '2026-12-01'])->assertSessionHasNoErrors();
    expect(($this->in)(fn () => $savings->fresh()?->is_active))->toBeFalse();

    // El nombre de la cuenta de cobro sigue al banco.
    $update($this->collection, ['name' => 'Otro nombre'])->assertSessionHasNoErrors();
    ($this->in)(fn () => app(SaveBankAccount::class)->handle([
        'bank_name' => 'Banco Unión', 'account_type' => null, 'account_number' => '301', 'holder_name' => 'Condominio', 'holder_document' => null, 'instructions' => null,
    ]));
    expect(($this->in)(fn () => Treasury::query()->where('kind', 'bank')->where('is_active', true)->pluck('name')->all()))->toBe(['Banco Unión · cuenta de cobro']);
});

it('la rendición muestra el detalle por caja cuando todas tienen saldo inicial', function () {
    ($this->pay)(PaymentMethod::Cash, 30_000);
    ($this->spend)(ExpenseMethod::Transfer, 10_000);
    $props = fn () => ($this->props)('/condominio/cobranza/rendiciones/2026-10', 'condominium/billing/monthly-reports/show');

    expect($props()['data']['treasuries'])->toBeNull();

    // La rendición arranca con 1000; las cajas con 950: 50 de diferencia.
    ($this->opening)($this->cash, '150')->assertSessionHasNoErrors();
    ($this->opening)($this->collection, '800')->assertSessionHasNoErrors();
    ($this->transfer)()->assertSessionHasNoErrors();
    ($this->closeOctober)();

    $snapshot = ($this->in)(fn () => MonthlyReport::query()->where('period', '2026-10-01')->sole()->snapshot);
    expect($snapshot['treasuries']['lines'])->toEqual([
        ['name' => 'Caja de efectivo', 'opening' => 15_000, 'in' => 30_000, 'out' => 0, 'transfers_in' => 0, 'transfers_out' => 20_000, 'closing' => 25_000],
        ['name' => 'BNB · cuenta de cobro', 'opening' => 80_000, 'in' => 0, 'out' => 10_000, 'transfers_in' => 20_000, 'transfers_out' => 0, 'closing' => 90_000],
    ])
        ->and($snapshot['treasuries']['total'])->toEqual(['opening' => 95_000, 'in' => 30_000, 'out' => 10_000, 'closing' => 115_000])
        ->and($snapshot['closing_balance'])->toBe(120_000)
        ->and($snapshot['treasuries']['difference'])->toBe(-5_000)
        ->and($props()['data']['treasuries']['difference'])->toBe(-5_000);

    // El PDF para residentes no muestra las cajas: solo ven la cuenta de cobro.
    $report = ($this->in)(fn () => MonthlyReport::query()->where('period', '2026-10-01')->sole());
    [$residents, $board] = ($this->in)(fn () => [MonthlyReportPdf::viewData($report, residents: true), MonthlyReportPdf::viewData($report)]);
    expect($residents['data']['treasuries'])->toBeNull()
        ->and($board['data']['treasuries']['lines'])->toHaveCount(2);
});

it('solo administración, contabilidad y directorio ven las cajas; el directorio no las cambia', function () {
    ($this->props)('/condominio/cobranza/cajas', 'condominium/billing/treasuries/index', CondominiumRole::Admin);
    $board = ($this->props)('/condominio/cobranza/cajas', 'condominium/billing/treasuries/index', CondominiumRole::Board);
    expect($board['can']['manage'])->toBeFalse();

    ($this->as)(CondominiumRole::Board)->post('/condominio/cobranza/cajas', ['name' => 'Otra'])->assertForbidden();
    ($this->as)(CondominiumRole::Board)->put('/condominio/cobranza/cajas/'.$this->cash->id, ['name' => 'Otra'])->assertForbidden();
    ($this->transfer)()->assertSessionHasNoErrors();
    ($this->as)(CondominiumRole::Board)->post('/condominio/cobranza/cajas/traspasos', ['from_treasury_id' => $this->cash->id, 'to_treasury_id' => $this->collection->id, 'amount' => '1', 'transferred_on' => '2026-12-01'])
        ->assertForbidden();

    foreach ([CondominiumRole::Owner, CondominiumRole::Guard] as $role) {
        ($this->as)($role)->get('/condominio/cobranza/cajas')->assertForbidden();
        ($this->as)($role)->get('/condominio/cobranza/cajas/'.$this->cash->id)->assertForbidden();
        ($this->as)($role)->get('/condominio/exportaciones/nueva/billing.treasury-movements?format=xlsx&treasury='.$this->cash->id)->assertForbidden();
    }

    // Las cajas de otro condominio no se abren.
    $other = Condominium::factory()->create();
    $foreign = app(TenantContext::class)->run($other->id, fn () => Treasury::query()->create(['kind' => 'cash', 'name' => 'Ajena', 'is_active' => true]));
    ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/cajas/'.$foreign->id)->assertNotFound();
});
