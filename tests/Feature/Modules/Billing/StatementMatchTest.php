<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\MoveToTreasury;
use App\Modules\Billing\Actions\RegisterExpense;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Actions\RegisterTreasuryTransfer;
use App\Modules\Billing\Actions\VoidExpense;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\BankStatement;
use App\Modules\Billing\Models\BankStatementLine;
use App\Modules\Billing\Models\BankStatementMatch;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Models\TreasuryTransfer;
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
use Inertia\Testing\AssertableInertia as Assert;

/*
 * CO2 (CON-02 … CON-04): cada línea del extracto se cruza con los movimientos de la cuenta: el
 * sistema propone, se confirma o se elige otro (uno o varios que sumen), se registra lo que falta o
 * se marca como que no corresponde.
 */

const MATCH_MAPPING = ['first_row' => 2, 'date' => 'A', 'description' => 'B', 'reference' => 'C', 'amounts' => 'split', 'debit' => 'D', 'credit' => 'E', 'decimal' => ','];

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

    $this->pay = fn (Unit $unit, int $amount, string $on, ?string $reference = null, ?Treasury $treasury = null) => ($this->in)(fn () => app(RegisterPayment::class)->handle([
        'unit_id' => $unit->id, 'method' => PaymentMethod::Transfer, 'amount' => $amount, 'paid_on' => CarbonImmutable::parse($on), 'reference' => $reference, 'treasury_id' => ($treasury ?? $this->bank)->id,
    ]));
    $this->spend = fn (int $amount, string $on) => ($this->in)(fn () => app(RegisterExpense::class)->handle([
        'account_id' => $this->fees->id, 'spent_on' => CarbonImmutable::parse($on), 'description' => 'Comisión', 'amount' => $amount, 'method' => ExpenseMethod::Transfer, 'treasury_id' => $this->bank->id,
    ]));

    $this->users = [];
    $this->as = function (CondominiumRole $role = CondominiumRole::Accountant) {
        if (! isset($this->users[$role->value])) {
            $this->users[$role->value] = User::factory()->create(['name' => 'Rosa Mamani']);
            app(AddMember::class)->handle($this->condominium, $this->users[$role->value], $role);
        }

        return $this->actingAs($this->users[$role->value])->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };

    // Importa un extracto (las filas, sin encabezado de banco) con saldos a mano.
    $this->statement = function (array $rows): BankStatement {
        $csv = implode("\n", ['Fecha;Descripción;Referencia;Débito;Crédito', ...$rows]);
        $response = ($this->as)()->post('/condominio/cobranza/cajas/'.$this->bank->id.'/extractos/archivo', ['file' => UploadedFile::fake()->createWithContent('extracto.csv', $csv)]);
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);
        ($this->as)()->post('/condominio/cobranza/cajas/'.$this->bank->id.'/extractos', [
            'file' => $query['file'], 'mapping' => MATCH_MAPPING, 'opening_balance' => '1000', 'closing_balance' => '1000',
        ])->assertSessionHasNoErrors();

        return ($this->in)(fn () => BankStatement::query()->latest('id')->firstOrFail());
    };
    $this->line = fn (BankStatement $statement, int $row) => ($this->in)(fn () => BankStatementLine::query()->where('bank_statement_id', $statement->id)->where('row', $row)->firstOrFail());
    $this->url = fn (BankStatement $statement, BankStatementLine $line, string $action) => '/condominio/cobranza/cajas/extractos/'.$statement->id.'/lineas/'.$line->id.'/'.$action;
    $this->matched = fn (BankStatementLine $line) => ($this->in)(fn () => BankStatementMatch::query()->where('bank_statement_line_id', $line->id)->orderBy('id')->get()->map->only(['movement_type', 'movement_id', 'amount'])->all());
});

it('propone el movimiento que calza y se confirma o se descarta', function () {
    $deposit = ($this->pay)($this->a101, 35_000, '2026-12-01', 'DEP-1');
    $first = ($this->pay)($this->a101, 20_000, '2026-12-08', 'TRF-9');
    $second = ($this->pay)($this->b202, 20_000, '2026-12-09', 'TRF-10');
    ($this->pay)($this->b202, 50_000, '2026-12-01');

    $statement = ($this->statement)([
        '02/12/2026;Depósito;DEP-1;;350,00',        // fila 2: calza, a un día
        '09/12/2026;Transferencia;TRF-10;;200,00',  // fila 3: dos de 200, gana la referencia
        '10/12/2026;Transferencia;;;200,00',        // fila 4: queda uno de 200, pero a 2 días
        '09/12/2026;Depósito;;;500,00',             // fila 5: el de 500 está a 8 días
        '05/12/2026;Comisión;;15,00;',              // fila 6: no hay egreso
    ]);

    $status = fn () => ($this->in)(fn () => BankStatementLine::query()->where('bank_statement_id', $statement->id)->orderBy('row')->pluck('status', 'row')->all());
    expect($status())->toBe([2 => 'proposed', 3 => 'proposed', 4 => 'proposed', 5 => 'pending', 6 => 'pending'])
        ->and(($this->matched)(($this->line)($statement, 2)))->toBe([['movement_type' => 'payment', 'movement_id' => $deposit->id, 'amount' => 35_000]])
        ->and(($this->matched)(($this->line)($statement, 3)))->toBe([['movement_type' => 'payment', 'movement_id' => $second->id, 'amount' => 20_000]])
        ->and(($this->matched)(($this->line)($statement, 4)))->toBe([['movement_type' => 'payment', 'movement_id' => $first->id, 'amount' => 20_000]]);

    ($this->as)()->post(($this->url)($statement, ($this->line)($statement, 2), 'confirmar'))->assertSessionHasNoErrors();
    ($this->as)()->post(($this->url)($statement, ($this->line)($statement, 4), 'rechazar'))->assertSessionHasNoErrors();
    expect($status())->toMatchArray([2 => 'matched', 4 => 'pending'])
        ->and(($this->line)($statement, 2)->resolved_by)->toBe($this->users['accountant']->id)
        ->and(($this->matched)(($this->line)($statement, 4)))->toBe([]);

    // Confirmada no se vuelve a confirmar; buscar de nuevo propone lo que quedó libre.
    ($this->as)()->post(($this->url)($statement, ($this->line)($statement, 2), 'confirmar'))->assertSessionHasErrors('line');
    ($this->as)()->post('/condominio/cobranza/cajas/extractos/'.$statement->id.'/proponer')->assertSessionHasNoErrors();
    expect($status())->toMatchArray([4 => 'proposed', 5 => 'pending']);
});

it('sin referencia que desempate, con dos candidatos no propone', function () {
    ($this->pay)($this->a101, 20_000, '2026-12-08');
    ($this->pay)($this->b202, 20_000, '2026-12-09');
    $statement = ($this->statement)(['09/12/2026;Transferencia;;;200,00']);

    expect(($this->line)($statement, 2)->status)->toBe('pending');
});

it('cruza una línea con varios movimientos que suman su monto', function () {
    $one = ($this->pay)($this->a101, 35_000, '2026-12-03');
    $two = ($this->pay)($this->b202, 35_000, '2026-12-04');
    $other = ($this->pay)($this->b202, 10_000, '2026-12-04');
    $elsewhere = ($this->pay)($this->a101, 5_000, '2026-12-04', null, $this->cash);
    $statement = ($this->statement)(['05/12/2026;Abonos QR del día;;;700,00', '06/12/2026;Depósito;;;100,00']);
    $line = ($this->line)($statement, 2);

    $post = fn (BankStatementLine $line, array $movements) => ($this->as)()->post(($this->url)($statement, $line, 'cruzar'), ['movements' => $movements]);

    $post($line, [['type' => 'payment', 'id' => $one->id]])->assertSessionHasErrors(['movements' => 'Los movimientos suman Bs. 350,00 y la línea es de Bs. 700,00.']);
    $post($line, [['type' => 'payment', 'id' => $one->id], ['type' => 'payment', 'id' => $elsewhere->id]])->assertSessionHasErrors('movements');
    $post($line, [['type' => 'payment', 'id' => $one->id], ['type' => 'payment', 'id' => $one->id]])->assertSessionHasErrors('movements');
    $post($line, [['type' => 'payment', 'id' => $one->id], ['type' => 'payment', 'id' => $two->id]])->assertSessionHasNoErrors();

    expect($line->fresh()->status)->toBe('matched')
        ->and(collect(($this->matched)($line))->pluck('movement_id')->all())->toBe([$one->id, $two->id]);

    // Un movimiento explica una sola línea.
    $post(($this->line)($statement, 3), [['type' => 'payment', 'id' => $one->id]])->assertSessionHasErrors('movements');
    $post(($this->line)($statement, 3), [['type' => 'payment', 'id' => $other->id]])->assertSessionHasNoErrors();

    // La página muestra lo cruzado y ya no lo ofrece.
    ($this->as)()->get('/condominio/cobranza/cajas/extractos/'.$statement->id)->assertInertia(fn (Assert $page) => $page
        ->component('condominium/billing/bank-statements/show')
        ->where('counts.matched', 2)
        ->where('lines.0.matches.1.label', fn (string $label) => str_contains($label, 'B-202'))
        ->where('candidates', fn ($candidates) => collect($candidates)->where('type', 'payment')->whereIn('id', [$one->id, $two->id, $other->id])->isEmpty())
        ->where('can.manage', true)
        ->has('options.accounts'));
});

it('registra lo que falta desde la línea', function () {
    $statement = ($this->statement)([
        '05/12/2026;Comisión mantenimiento;C-1;15,00;',
        '06/12/2026;Depósito sin aviso;DEP-7;;350,00',
        '07/12/2026;Depósito en efectivo;;;1.000,00',
    ]);
    $fee = ($this->line)($statement, 2);

    ($this->as)()->post(($this->url)($statement, $fee, 'registrar'), ['kind' => 'payment', 'unit_id' => $this->a101->id])->assertSessionHasErrors('kind');
    ($this->as)()->post(($this->url)($statement, $fee, 'registrar'), ['kind' => 'expense'])->assertSessionHasErrors('account_id');
    ($this->as)()->post(($this->url)($statement, $fee, 'registrar'), ['kind' => 'expense', 'account_id' => $this->fees->id])->assertSessionHasNoErrors();

    $expense = ($this->in)(fn () => Expense::query()->sole());
    expect($expense->only(['amount', 'description', 'reference', 'treasury_id']))->toBe(['amount' => 1_500, 'description' => 'Comisión mantenimiento', 'reference' => 'C-1', 'treasury_id' => $this->bank->id])
        ->and($expense->spent_on->toDateString())->toBe('2026-12-05')
        ->and($expense->method)->toBe(ExpenseMethod::Transfer)
        ->and($fee->fresh()->status)->toBe('registered')
        ->and(($this->matched)($fee))->toBe([['movement_type' => 'expense', 'movement_id' => $expense->id, 'amount' => -1_500]]);

    ($this->as)()->post(($this->url)($statement, ($this->line)($statement, 3), 'registrar'), ['kind' => 'payment', 'unit_id' => $this->b202->id])->assertSessionHasNoErrors();
    $payment = ($this->in)(fn () => Payment::query()->sole());
    expect($payment->only(['unit_id', 'amount', 'reference', 'treasury_id']))->toBe(['unit_id' => $this->b202->id, 'amount' => 35_000, 'reference' => 'DEP-7', 'treasury_id' => $this->bank->id]);

    // El efectivo que se depositó: un traspaso de la caja al banco.
    ($this->as)()->post(($this->url)($statement, ($this->line)($statement, 4), 'registrar'), ['kind' => 'transfer', 'treasury_id' => $this->cash->id])->assertSessionHasNoErrors();
    $transfer = ($this->in)(fn () => TreasuryTransfer::query()->sole());
    expect($transfer->only(['from_treasury_id', 'to_treasury_id', 'amount']))->toBe(['from_treasury_id' => $this->cash->id, 'to_treasury_id' => $this->bank->id, 'amount' => 100_000]);

    // Deshacer no borra el movimiento: queda en la cuenta, para cruzar de nuevo.
    ($this->as)()->post(($this->url)($statement, $fee, 'deshacer'))->assertSessionHasNoErrors();
    expect($fee->fresh()->status)->toBe('pending')
        ->and(($this->in)(fn () => Expense::query()->whereNull('voided_at')->count()))->toBe(1);
});

it('no corresponde pide una nota y se deshace', function () {
    $statement = ($this->statement)(['05/12/2026;Débito por error;;99,00;']);
    $line = ($this->line)($statement, 2);

    ($this->as)()->post(($this->url)($statement, $line, 'no-corresponde'), ['note' => ''])->assertSessionHasErrors('note');
    ($this->as)()->post(($this->url)($statement, $line, 'no-corresponde'), ['note' => 'El banco lo revirtió el 6'])->assertSessionHasNoErrors();
    expect($line->fresh()->only(['status', 'note']))->toBe(['status' => 'ignored', 'note' => 'El banco lo revirtió el 6']);

    ($this->as)()->post(($this->url)($statement, $line, 'deshacer'))->assertSessionHasNoErrors();
    expect($line->fresh()->only(['status', 'note']))->toBe(['status' => 'pending', 'note' => null]);
});

it('anular o cambiar de caja un movimiento cruzado devuelve la línea a por revisar', function () {
    $expense = ($this->spend)(1_500, '2026-12-05');
    $payment = ($this->pay)($this->a101, 35_000, '2026-12-02');
    $transfer = ($this->in)(fn () => app(RegisterTreasuryTransfer::class)->handle(['from_treasury_id' => $this->bank->id, 'to_treasury_id' => $this->cash->id, 'amount' => 5_000, 'transferred_on' => CarbonImmutable::parse('2026-12-04')]));
    $statement = ($this->statement)(['05/12/2026;Comisión;;15,00;', '02/12/2026;Depósito;;;350,00', '04/12/2026;Retiro;;50,00;']);

    foreach ([2, 3, 4] as $row) {
        ($this->as)()->post(($this->url)($statement, ($this->line)($statement, $row), 'confirmar'))->assertSessionHasNoErrors();
    }

    ($this->in)(fn () => app(VoidExpense::class)->handle($expense, 'Duplicado'));
    ($this->in)(fn () => app(MoveToTreasury::class)->handle($payment, $this->cash->id));
    ($this->as)()->post('/condominio/cobranza/cajas/traspasos/'.$transfer->id.'/anular', ['reason' => 'Mal cargado']);

    expect(($this->in)(fn () => BankStatementLine::query()->orderBy('row')->pluck('status')->all()))->toBe(['pending', 'pending', 'pending'])
        ->and(($this->in)(fn () => BankStatementMatch::query()->count()))->toBe(0);
});

it('el extracto se borra con propuestas, no con líneas resueltas', function () {
    ($this->pay)($this->a101, 35_000, '2026-12-02');
    $statement = ($this->statement)(['02/12/2026;Depósito;;;350,00']);
    expect(($this->line)($statement, 2)->status)->toBe('proposed');

    ($this->as)()->post(($this->url)($statement, ($this->line)($statement, 2), 'confirmar'));
    ($this->as)()->delete('/condominio/cobranza/cajas/extractos/'.$statement->id)->assertSessionHasErrors('statement');

    ($this->as)()->post(($this->url)($statement, ($this->line)($statement, 2), 'deshacer'));
    ($this->as)()->post('/condominio/cobranza/cajas/extractos/'.$statement->id.'/proponer');
    ($this->as)()->delete('/condominio/cobranza/cajas/extractos/'.$statement->id)->assertSessionHasNoErrors();
    expect(($this->in)(fn () => BankStatement::query()->count()))->toBe(0)
        ->and(($this->in)(fn () => BankStatementMatch::query()->count()))->toBe(0);
});

it('el directorio ve sin tocar y una línea de otro extracto no entra', function () {
    $statement = ($this->statement)(['05/12/2026;Comisión;;15,00;']);
    $other = ($this->statement)(['06/12/2026;Comisión;;16,00;']);
    $line = ($this->line)($statement, 2);

    ($this->as)(CondominiumRole::Board)->get('/condominio/cobranza/cajas/extractos/'.$statement->id)->assertInertia(fn (Assert $page) => $page
        ->where('can.manage', false)->where('candidates', [])->where('options', null));
    ($this->as)(CondominiumRole::Board)->post(($this->url)($statement, $line, 'no-corresponde'), ['note' => 'x'])->assertForbidden();
    ($this->as)(CondominiumRole::Board)->post('/condominio/cobranza/cajas/extractos/'.$statement->id.'/proponer')->assertForbidden();

    ($this->as)()->post(($this->url)($other, $line, 'no-corresponde'), ['note' => 'x'])->assertNotFound();
    expect($line->fresh()->status)->toBe('pending');
});
