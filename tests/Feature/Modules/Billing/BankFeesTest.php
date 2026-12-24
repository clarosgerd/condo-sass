<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterExpense;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\BankStatement;
use App\Modules\Billing\Models\BankStatementLine;
use App\Modules\Billing\Models\BankStatementMatch;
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
use Inertia\Testing\AssertableInertia as Assert;

/*
 * CO3 (CON-06, CON-07): los gastos del banco que se cargan solos al importar y la acreditación diaria
 * de los pagos por QR, que se propone junta con los abonos de ese día.
 */

const FEES_MAPPING = ['first_row' => 2, 'date' => 'A', 'description' => 'B', 'reference' => 'C', 'amounts' => 'split', 'debit' => 'D', 'credit' => 'E', 'decimal' => ','];

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-12-20 15:00', 'America/La_Paz'));
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->in = fn (Closure $callback) => app(TenantContext::class)->run($this->condominium->id, $callback);

    [$this->bank, $this->cash, $this->a101, $this->b202, $this->fees] = ($this->in)(fn () => [
        Treasury::query()->create(['kind' => 'bank', 'name' => 'Banco Unión', 'is_active' => true, 'opening_balance' => 100_000, 'opening_on' => '2026-12-01']),
        Treasuries::cash(),
        Unit::factory()->create(['code' => 'A-101']),
        Unit::factory()->create(['code' => 'B-202']),
        Account::factory()->create(['code' => 'BANC', 'name' => 'Gastos bancarios', 'type' => AccountType::Expense]),
    ]);

    $this->pay = fn (Unit $unit, int $amount, string $on, ?string $reference = null, ?Treasury $treasury = null, PaymentMethod $method = PaymentMethod::Transfer) => ($this->in)(fn () => app(RegisterPayment::class)->handle([
        'unit_id' => $unit->id, 'method' => $method, 'amount' => $amount, 'paid_on' => CarbonImmutable::parse($on), 'reference' => $reference, 'treasury_id' => ($treasury ?? $this->bank)->id,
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
            'file' => $query['file'], 'mapping' => FEES_MAPPING, 'opening_balance' => '1000', 'closing_balance' => '1000',
        ])->assertSessionHasNoErrors();

        return ($this->in)(fn () => BankStatement::query()->latest('id')->firstOrFail());
    };
    $this->line = fn (BankStatement $statement, int $row) => ($this->in)(fn () => BankStatementLine::query()->where('bank_statement_id', $statement->id)->where('row', $row)->firstOrFail());
    $this->url = fn (BankStatement $statement, BankStatementLine $line, string $action) => '/condominio/cobranza/cajas/extractos/'.$statement->id.'/lineas/'.$line->id.'/'.$action;
    $this->matched = fn (BankStatementLine $line) => ($this->in)(fn () => BankStatementMatch::query()->where('bank_statement_line_id', $line->id)->orderBy('id')->get()->map->only(['movement_type', 'movement_id', 'amount'])->all());
});

it('carga solos los gastos del banco al importar, sin repetir los que ya estaban', function () {
    $loaded = ($this->spend)(1_000, '2026-12-03');

    $statement = ($this->statement)([
        '03/12/2026;Comisión por transferencia;;10,00;',      // fila 2: ya estaba cargada: se propone
        '05/12/2026;COMISION TRANSFERENCIA;CM-5;15,00;',     // fila 3: se carga sola
        '06/12/2026;I.T.F.;;0,30;',                          // fila 4: el ITF, con puntos
        '30/12/2026;Mant. cta. diciembre;;20,00;',           // fila 5: mantenimiento de cuenta
        '07/12/2026;Transferencia mantenimiento ascensor;;800,00;', // fila 6: no es del banco
        '08/12/2026;Comisión devuelta;;;15,00',              // fila 7: un crédito no es gasto
    ]);

    $status = fn () => ($this->in)(fn () => BankStatementLine::query()->where('bank_statement_id', $statement->id)->orderBy('row')->pluck('status', 'row')->all());
    expect($status())->toBe([2 => 'proposed', 3 => 'registered', 4 => 'registered', 5 => 'registered', 6 => 'pending', 7 => 'pending'])
        ->and(($this->matched)(($this->line)($statement, 2)))->toBe([['movement_type' => 'expense', 'movement_id' => $loaded->id, 'amount' => -1_000]]);

    $line = ($this->line)($statement, 3);
    $expense = ($this->in)(fn () => Expense::query()->findOrFail(($this->matched)($line)[0]['movement_id']));
    expect($expense->account_id)->toBe($this->fees->id)
        ->and($expense->amount)->toBe(1_500)
        ->and($expense->spent_on->toDateString())->toBe('2026-12-05')
        ->and($expense->reference)->toBe('CM-5')
        ->and($expense->treasury_id)->toBe($this->bank->id)
        ->and($line->note)->toBe('Gasto bancario: se cargó solo al importar.')
        ->and(($this->in)(fn () => Expense::query()->where('account_id', $this->fees->id)->count()))->toBe(4);
});

it('usa la regla de cada cuenta: otra cuenta de egreso, otras palabras o apagada', function () {
    [$other, $inactive] = ($this->in)(fn () => [
        Account::factory()->create(['code' => 'COMI', 'name' => 'Comisiones', 'type' => AccountType::Expense]),
        Account::factory()->create(['code' => 'VIEJ', 'name' => 'Vieja', 'type' => AccountType::Expense, 'is_active' => false]),
    ]);
    $rule = fn (array $data) => ($this->as)()->put('/condominio/cobranza/cajas/'.$this->bank->id.'/extractos/gastos-bancarios', $data);

    ($this->as)()->get('/condominio/cobranza/cajas/'.$this->bank->id.'/extractos')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('condominium/billing/bank-statements/index')
            ->where('bank_fees.account_id', null)->where('bank_fees.words', ['ITF', 'COMISION', 'MANTENIMIENTO DE CUENTA', 'MANT CTA'])->where('can.update', true));

    $rule(['account_id' => $inactive->id, 'words' => 'cargo'])->assertSessionHasErrors('account_id');
    $rule(['account_id' => $other->id, 'words' => "Cargo por servicio, comisión\nITF, itf"])->assertSessionHasNoErrors();
    expect($this->bank->refresh()->bank_fee_words)->toBe(['CARGO POR SERVICIO', 'COMISION', 'ITF']);
    ($this->as)()->get('/condominio/cobranza/cajas/'.$this->bank->id.'/extractos')
        ->assertInertia(fn (Assert $page) => $page->where('bank_fees.account_id', $other->id)
            ->where('bank_fees.accounts', fn ($accounts) => collect($accounts)->pluck('label')->doesntContain('BANC · Gastos bancarios')));

    $statement = ($this->statement)([
        '05/12/2026;Cargo por servicio;;12,00;',
        '06/12/2026;Mantenimiento de cuenta;;20,00;',
    ]);
    $line = ($this->line)($statement, 2);
    expect($line->status)->toBe('registered')
        ->and(($this->in)(fn () => Expense::query()->findOrFail(($this->matched)($line)[0]['movement_id'])->account_id))->toBe($other->id)
        ->and(($this->line)($statement, 3)->status)->toBe('pending');

    $rule(['account_id' => null, 'words' => ''])->assertSessionHasNoErrors();
    $later = ($this->statement)(['07/12/2026;Comisión;;15,00;']);
    expect(($this->line)($later, 2)->status)->toBe('pending');

    ($this->as)(CondominiumRole::Board)->put('/condominio/cobranza/cajas/'.$this->bank->id.'/extractos/gastos-bancarios', ['words' => 'itf'])->assertForbidden();
    ($this->as)()->put('/condominio/cobranza/cajas/'.$this->cash->id.'/extractos/gastos-bancarios', ['words' => 'itf'])->assertSessionHasErrors('words');
});

it('sin cuenta elegida crea «Gastos bancarios» al usarla', function () {
    ($this->in)(fn () => $this->fees->forceFill(['code' => 'OTRA'])->save());

    $statement = ($this->statement)(['05/12/2026;ITF;;0,30;']);
    $account = ($this->in)(fn () => Account::query()->where('code', 'BANC')->firstOrFail());

    expect($account->name)->toBe('Gastos bancarios')->and($account->type)->toBe(AccountType::Expense)->and($account->is_system)->toBeTrue()
        ->and(($this->in)(fn () => Expense::query()->findOrFail(($this->matched)(($this->line)($statement, 2))[0]['movement_id'])->account_id))->toBe($account->id);
});

it('propone juntos los pagos por QR de un día con la acreditación del banco', function () {
    $qr = fn (Unit $unit, int $amount, string $on) => ($this->pay)($unit, $amount, $on, null, null, PaymentMethod::Qr);
    $one = $qr($this->a101, 35_000, '2026-12-04');
    $two = $qr($this->b202, 20_000, '2026-12-04');
    ($this->pay)($this->a101, 5_000, '2026-12-04');          // una transferencia del mismo día no entra
    $qr($this->a101, 10_000, '2026-12-07');                    // el 7: un solo pago, va solo
    $qr($this->a101, 30_000, '2026-12-09');                    // el 9 y el 10 suman lo mismo:
    $qr($this->b202, 30_000, '2026-12-09');                    // no se propone ninguno
    $qr($this->a101, 30_000, '2026-12-10');
    $qr($this->b202, 30_000, '2026-12-10');

    $statement = ($this->statement)([
        '05/12/2026;Abono QR del día;;;550,00',  // fila 2: los dos QR del 4
        '07/12/2026;Abono QR del día;;;100,00',  // fila 3: uno solo, la propuesta de siempre
        '11/12/2026;Abono QR del día;;;600,00',  // fila 4: calzan dos días
    ]);

    expect(($this->line)($statement, 2)->status)->toBe('proposed')
        ->and(($this->matched)(($this->line)($statement, 2)))->toBe([
            ['movement_type' => 'payment', 'movement_id' => $one->id, 'amount' => 35_000],
            ['movement_type' => 'payment', 'movement_id' => $two->id, 'amount' => 20_000],
        ])
        ->and(($this->line)($statement, 3)->status)->toBe('proposed')
        ->and(($this->line)($statement, 4)->status)->toBe('pending');

    ($this->as)()->post(($this->url)($statement, ($this->line)($statement, 2), 'confirmar'))->assertSessionHasNoErrors();
    expect(($this->line)($statement, 2)->status)->toBe('matched');
});
