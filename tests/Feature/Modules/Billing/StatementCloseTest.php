<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\MoveToTreasury;
use App\Modules\Billing\Actions\RegisterExpense;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Actions\VoidExpense;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\BankStatement;
use App\Modules\Billing\Models\BankStatementLine;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Support\Treasuries;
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
 * CO2b (CON-05): la conciliación de un extracto se cierra cuando cuadra: saldo del banco = saldo del
 * sistema − en tránsito + lo registrado después + lo que no corresponde. Cerrada, lo conciliado no
 * se toca; se reabre con motivo.
 */

const CLOSE_MAPPING = ['first_row' => 2, 'date' => 'A', 'description' => 'B', 'reference' => 'C', 'amounts' => 'split', 'debit' => 'D', 'credit' => 'E', 'decimal' => ','];

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-12-20 15:00', 'America/La_Paz'));
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->in = fn (Closure $callback) => app(TenantContext::class)->run($this->condominium->id, $callback);

    [$this->bank, $this->cash, $this->a101, $this->b202, $this->fees] = ($this->in)(fn () => [
        // CO3: sin la regla de los gastos bancarios, que se prueba en BankFeesTest.
        Treasury::query()->create(['kind' => 'bank', 'name' => 'Banco Unión', 'is_active' => true, 'opening_balance' => 100_000, 'opening_on' => '2026-12-01', 'bank_fee_words' => []]),
        Treasuries::cash(),
        Unit::factory()->create(['code' => 'A-101']),
        Unit::factory()->create(['code' => 'B-202']),
        Account::factory()->create(['code' => 'BANC', 'name' => 'Gastos bancarios', 'type' => AccountType::Expense]),
    ]);

    $this->users = [];
    $this->as = function (CondominiumRole $role = CondominiumRole::Accountant) {
        if (! isset($this->users[$role->value])) {
            $this->users[$role->value] = User::factory()->create(['name' => 'Rosa Mamani']);
            app(AddMember::class)->handle($this->condominium, $this->users[$role->value], $role);
        }

        return $this->actingAs($this->users[$role->value])->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
    $this->statement = function (array $rows, string $opening, string $closing): BankStatement {
        $csv = implode("\n", ['Fecha;Descripción;Referencia;Débito;Crédito', ...$rows]);
        $response = ($this->as)()->post('/condominio/cobranza/cajas/'.$this->bank->id.'/extractos/archivo', ['file' => UploadedFile::fake()->createWithContent('extracto.csv', $csv)]);
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);
        ($this->as)()->post('/condominio/cobranza/cajas/'.$this->bank->id.'/extractos', [
            'file' => $query['file'], 'mapping' => CLOSE_MAPPING, 'opening_balance' => $opening, 'closing_balance' => $closing,
        ])->assertSessionHasNoErrors();

        return ($this->in)(fn () => BankStatement::query()->latest('id')->firstOrFail());
    };
    $this->line = fn (BankStatement $statement, int $row) => ($this->in)(fn () => BankStatementLine::query()->where('bank_statement_id', $statement->id)->where('row', $row)->firstOrFail());
    $this->do = fn (BankStatement $statement, int $row, string $action, array $data = []) => ($this->as)()
        ->post('/condominio/cobranza/cajas/extractos/'.$statement->id.'/lineas/'.($this->line)($statement, $row)->id.'/'.$action, $data);
    $this->page = function (BankStatement $statement, CondominiumRole $role = CondominiumRole::Accountant): array {
        $props = [];
        ($this->as)($role)->get('/condominio/cobranza/cajas/extractos/'.$statement->id)->assertOk()->assertInertia(function (Assert $page) use (&$props) {
            $page->component('condominium/billing/bank-statements/show');
            $props = $page->toArray()['props'];
        });

        return $props;
    };

    /*
     * Diciembre: abono de A-101 el 2 (en el banco el 2); un cheque de 120 el 4 que el banco no cobró
     * (en tránsito); un débito por error el 6 y su reversión el 7; una comisión de 15 el 8 que no
     * estaba (se registra desde la línea); y 200 de B-202 que el banco acreditó el 10 y el sistema
     * registró el 11.
     */
    $this->december = function (): BankStatement {
        ($this->in)(function () {
            app(RegisterPayment::class)->handle(['unit_id' => $this->a101->id, 'method' => PaymentMethod::Transfer, 'amount' => 35_000, 'paid_on' => CarbonImmutable::parse('2026-12-02'), 'treasury_id' => $this->bank->id]);
            $this->check = app(RegisterExpense::class)->handle(['account_id' => $this->fees->id, 'spent_on' => CarbonImmutable::parse('2026-12-04'), 'description' => 'Cheque al plomero', 'amount' => 12_000, 'method' => ExpenseMethod::Check, 'reference' => 'CH-77', 'treasury_id' => $this->bank->id]);
            $this->late = app(RegisterPayment::class)->handle(['unit_id' => $this->b202->id, 'method' => PaymentMethod::Transfer, 'amount' => 20_000, 'paid_on' => CarbonImmutable::parse('2026-12-11'), 'treasury_id' => $this->bank->id]);
        });

        // 1000 + 350 − 99 + 99 − 15 + 200 = 1535.
        $statement = ($this->statement)([
            '02/12/2026;Depósito A-101;;;350,00',
            '06/12/2026;Débito por error;;99,00;',
            '07/12/2026;Reversión;;;99,00',
            '08/12/2026;Comisión;;15,00;',
            '10/12/2026;Transferencia B-202;;;200,00',
        ], '1000', '1535');

        ($this->do)($statement, 2, 'confirmar')->assertSessionHasNoErrors();
        ($this->do)($statement, 6, 'confirmar')->assertSessionHasNoErrors();
        ($this->do)($statement, 3, 'no-corresponde', ['note' => 'Error del banco'])->assertSessionHasNoErrors();
        ($this->do)($statement, 4, 'no-corresponde', ['note' => 'Reversión del error'])->assertSessionHasNoErrors();

        return $statement;
    };
    $this->close = fn (BankStatement $statement, CondominiumRole $role = CondominiumRole::Accountant) => ($this->as)($role)->post('/condominio/cobranza/cajas/extractos/'.$statement->id.'/cerrar');
});

it('cierra cuando cuadra, con lo que está en tránsito, lo registrado después y lo que no corresponde', function () {
    $statement = ($this->december)();

    // Falta la comisión: no cierra.
    $open = ($this->page)($statement)['reconciliation'];
    expect($open)->toMatchArray(['unresolved' => 1, 'balanced' => false]);
    ($this->close)($statement)->assertSessionHasErrors(['statement' => 'Queda una línea por revisar hasta el 10/12/2026.']);

    ($this->do)($statement, 5, 'registrar', ['kind' => 'expense', 'account_id' => $this->fees->id])->assertSessionHasNoErrors();

    $result = ($this->page)($statement)['reconciliation'];
    // Sistema al 10: 1000 + 350 − 120 − 15 = 1215; − (−120) en tránsito + 200 después + 0 = 1535.
    expect($result)->toMatchArray([
        'bank' => 153_500, 'system' => 121_500, 'transit_total' => -12_000, 'later_total' => 20_000, 'ignored_total' => 0,
        'unresolved' => 0, 'difference' => 0, 'balanced' => true,
    ])
        ->and($result['transit'][0])->toMatchArray(['date' => '2026-12-04', 'detail' => 'CH-77 · Cheque al plomero', 'amount' => -12_000])
        ->and($result['later'][0])->toMatchArray(['date' => '2026-12-11', 'amount' => 20_000])
        ->and(array_column($result['ignored'], 'detail'))->toBe(['Error del banco', 'Reversión del error']);

    ($this->close)($statement)->assertSessionHasNoErrors();
    $statement->refresh();
    expect($statement->isClosed())->toBeTrue()
        ->and($statement->closed_by)->toBe($this->users['accountant']->id)
        ->and($statement->reconciliation)->toMatchArray(['difference' => 0, 'system' => 121_500]);

    $page = ($this->page)($statement);
    expect($page['can'])->toMatchArray(['manage' => false, 'close' => false, 'reopen' => true, 'delete' => false])
        ->and($page['candidates'])->toBe([])
        ->and($page['statement']['closed_by'])->toBe('Rosa Mamani');
    ($this->as)()->get('/condominio/cobranza/cajas/'.$this->bank->id.'/extractos')
        ->assertInertia(fn (Assert $page) => $page->where('statements.0.closed_at', fn (?string $closed) => $closed !== null));
});

it('no cierra con diferencia ni sin saldo inicial', function () {
    ($this->in)(fn () => app(RegisterPayment::class)->handle(['unit_id' => $this->a101->id, 'method' => PaymentMethod::Transfer, 'amount' => 35_000, 'paid_on' => CarbonImmutable::parse('2026-12-02'), 'treasury_id' => $this->bank->id]));
    // El banco dice 1360: diez de más.
    $statement = ($this->statement)(['02/12/2026;Depósito A-101;;;350,00'], '1010', '1360');
    ($this->do)($statement, 2, 'confirmar');

    expect(($this->page)($statement)['reconciliation'])->toMatchArray(['difference' => 1_000, 'balanced' => false]);
    ($this->close)($statement)->assertSessionHasErrors(['statement' => 'No cuadra: hay una diferencia de Bs. 10,00.']);

    ($this->in)(fn () => $this->bank->update(['opening_on' => null, 'opening_balance' => 0]));
    expect(($this->page)($statement)['reconciliation'])->toMatchArray(['system' => null, 'difference' => null]);
    ($this->close)($statement)->assertSessionHasErrors(['statement' => 'Cargá el saldo inicial de la cuenta en Cajas para poder conciliar.']);
});

it('cerrada, lo conciliado no se anula ni cambia de caja y sus líneas no se tocan', function () {
    $statement = ($this->december)();
    ($this->do)($statement, 5, 'registrar', ['kind' => 'expense', 'account_id' => $this->fees->id]);
    ($this->close)($statement)->assertSessionHasNoErrors();
    $fee = ($this->in)(fn () => Expense::query()->where('description', 'Comisión')->sole());

    expect(fn () => ($this->in)(fn () => app(VoidExpense::class)->handle($fee, 'Duplicado')))
        ->toThrow(ValidationException::class, 'Está conciliado en el extracto del 02/12/2026 al 10/12/2026, que está cerrado: reabrilo para cambiarlo.');
    expect(fn () => ($this->in)(fn () => app(MoveToTreasury::class)->handle($this->late, $this->cash->id)))->toThrow(ValidationException::class);
    expect($fee->fresh()->voided_at)->toBeNull()
        ->and($this->late->fresh()->treasury_id)->toBe($this->bank->id);

    // Lo que no está conciliado (el cheque en tránsito) sí se anula; el reporte cerrado no cambia.
    ($this->in)(fn () => app(VoidExpense::class)->handle($this->check, 'Se anuló el cheque'));
    expect(($this->page)($statement)['reconciliation']['transit_total'])->toBe(-12_000);

    ($this->do)($statement, 2, 'deshacer')->assertSessionHasErrors('statement');
    ($this->as)()->post('/condominio/cobranza/cajas/extractos/'.$statement->id.'/proponer')->assertSessionHasErrors('statement');
    ($this->as)()->delete('/condominio/cobranza/cajas/extractos/'.$statement->id)->assertSessionHasErrors('statement');
    ($this->close)($statement)->assertSessionHasErrors(['statement' => 'Este extracto ya está cerrado.']);
});

it('se reabre con motivo, el último primero', function () {
    $first = ($this->december)();
    ($this->do)($first, 5, 'registrar', ['kind' => 'expense', 'account_id' => $this->fees->id]);
    ($this->close)($first)->assertSessionHasNoErrors();

    // El siguiente: una comisión que no corresponde. 1535 − 5 = 1530.
    $second = ($this->statement)(['12/12/2026;Comisión cobrada por error;;5,00;'], '1535', '1530');
    ($this->do)($second, 2, 'no-corresponde', ['note' => 'La devuelven en enero']);
    ($this->close)($second)->assertSessionHasNoErrors();

    $reopen = fn (BankStatement $statement, string $reason) => ($this->as)()->post('/condominio/cobranza/cajas/extractos/'.$statement->id.'/reabrir', ['reason' => $reason]);
    $reopen($first, '')->assertSessionHasErrors('reason');
    $reopen($first, 'Faltó un abono')->assertSessionHasErrors(['reason' => 'Primero reabrí el extracto del 12/12/2026 al 12/12/2026.']);
    $reopen($second, 'Revisar la comisión')->assertSessionHasNoErrors();
    $reopen($first, 'Faltó un abono')->assertSessionHasNoErrors();

    $first->refresh();
    expect($first->isClosed())->toBeFalse()
        ->and($first->reconciliation)->toBeNull()
        ->and($first->reopen_reason)->toBe('Faltó un abono')
        ->and($first->reopened_by)->toBe($this->users['accountant']->id);
    ($this->do)($first, 2, 'deshacer')->assertSessionHasNoErrors();
});

it('el reporte sale en Excel y el directorio lo baja sin poder cerrar', function () {
    $statement = ($this->december)();
    ($this->do)($statement, 5, 'registrar', ['kind' => 'expense', 'account_id' => $this->fees->id]);

    $board = ($this->page)($statement, CondominiumRole::Board);
    expect($board['can'])->toMatchArray(['close' => false, 'reopen' => false]);
    ($this->close)($statement, CondominiumRole::Board)->assertForbidden();
    ($this->close)($statement)->assertSessionHasNoErrors();
    ($this->as)(CondominiumRole::Board)->post('/condominio/cobranza/cajas/extractos/'.$statement->id.'/reabrir', ['reason' => 'x'])->assertForbidden();

    $response = ($this->as)(CondominiumRole::Board)->get('/condominio/exportaciones/nueva/billing.bank-reconciliation?format=xlsx&statement='.$statement->id)->assertOk();
    $rows = array_slice(IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false), 5);
    $concepts = array_column($rows, 2);

    expect($concepts)->toContain('Diferencia', 'Saldo final según el banco', 'Débito por error', 'Transferencia B-202')
        ->and(array_column($rows, 3))->toContain('CH-77 · Cheque al plomero')
        ->and(array_column($rows, 0))->toContain('Resumen', 'En tránsito', 'Registrado después', 'No corresponde', 'Extracto');

    ($this->as)(CondominiumRole::Board)->get('/condominio/exportaciones/nueva/billing.bank-reconciliation?format=pdf&statement='.$statement->id)->assertOk();
    ($this->as)(CondominiumRole::Owner)->get('/condominio/exportaciones/nueva/billing.bank-reconciliation?format=xlsx&statement='.$statement->id)->assertForbidden();
});
