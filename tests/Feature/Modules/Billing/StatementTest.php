<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Models\BankStatement;
use App\Modules\Billing\Models\BankStatementLine;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Support\Treasuries;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/*
 * CO1 (CON-01): el extracto del banco se importa en dos pasos (subir, elegir columnas con vista
 * previa), todo o nada, sin repetir líneas que ya estaban.
 */

const STATEMENT_SPLIT = ['first_row' => 4, 'date' => 'A', 'description' => 'B', 'reference' => 'C', 'amounts' => 'split', 'debit' => 'D', 'credit' => 'E', 'balance' => 'F', 'decimal' => ','];

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-12-20 15:00', 'America/La_Paz'));
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->in = fn (Closure $callback) => app(TenantContext::class)->run($this->condominium->id, $callback);
    // CO3: sin la regla de los gastos bancarios, que se prueba en BankFeesTest.
    $this->bank = ($this->in)(fn () => Treasury::query()->create(['kind' => 'bank', 'name' => 'Banco Unión', 'is_active' => true, 'bank_fee_words' => []]));

    $this->users = [];
    $this->as = function (CondominiumRole $role = CondominiumRole::Accountant) {
        if (! isset($this->users[$role->value])) {
            $this->users[$role->value] = User::factory()->create(['name' => 'Rosa Mamani']);
            app(AddMember::class)->handle($this->condominium, $this->users[$role->value], $role);
        }

        return $this->actingAs($this->users[$role->value])->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
    $this->base = fn (?Treasury $treasury = null) => '/condominio/cobranza/cajas/'.($treasury ?? $this->bank)->id.'/extractos';
    $this->csv = fn (string $content, string $name = 'extracto.csv') => UploadedFile::fake()->createWithContent($name, $content);

    // Sube el archivo y devuelve el nombre con el que quedó guardado.
    $this->upload = function (UploadedFile $file, ?Treasury $treasury = null): string {
        $response = ($this->as)()->post(($this->base)($treasury).'/archivo', ['file' => $file])->assertRedirect();
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);

        return (string) $query['file'];
    };
    $this->import = fn (string $token, array $mapping = STATEMENT_SPLIT, array $extra = []) => ($this->as)()
        ->post(($this->base)(), ['file' => $token, 'file_name' => 'extracto.csv', 'mapping' => $mapping, ...$extra]);
    $this->props = function (string $url, string $component, CondominiumRole $role = CondominiumRole::Accountant): array {
        $props = [];
        ($this->as)($role)->get($url)->assertOk()->assertInertia(function (Assert $page) use (&$props, $component) {
            $page->component($component);
            $props = $page->toArray()['props'];
        });

        return $props;
    };
    $this->lines = fn () => ($this->in)(fn () => BankStatementLine::query()->orderBy('posted_on')->orderBy('row')->get());
});

/** El extracto típico: títulos arriba, débito y crédito separados, coma decimal, punto y coma, total abajo. */
function statementCsv(): string
{
    return implode("\n", [
        'Banco Demo;;;;;',
        'Cuenta;1-000000;;;;',
        'Fecha;Descripción;Referencia;Débito;Crédito;Saldo',
        '01/12/2026;Saldo anterior;;;;1.000,00',
        '02/12/2026;Depósito A-101;DEP-1;;350,00;1.350,00',
        '05/12/2026;Pago luz;CH-9;120,50;;1.229,50',
        '05/12/2026;Comisión;;10,00;;1.219,50',
        '05/12/2026;Comisión;;10,00;;1.209,50',
        ';Totales;;140,50;350,00;',
    ]);
}

it('sube el archivo, adivina dónde empiezan los movimientos y muestra la vista previa', function () {
    $token = ($this->upload)(($this->csv)(statementCsv()));

    expect($token)->toMatch('/^[0-9a-f-]{36}\.csv$/');
    Storage::disk('local')->assertExists('statements/'.$this->condominium->id.'/pending/'.$token);

    $page = ($this->props)(($this->base)().'/nuevo?file='.$token.'&name=extracto.csv', 'condominium/billing/bank-statements/create');
    expect($page['columns'])->toBe(['A', 'B', 'C', 'D', 'E', 'F'])
        ->and($page['total_rows'])->toBe(9)
        ->and($page['rows'][2])->toBe(['Fecha', 'Descripción', 'Referencia', 'Débito', 'Crédito', 'Saldo'])
        ->and($page['mapping'])->toMatchArray(['first_row' => 4, 'date' => 'A'])
        ->and($page['saved'])->toBeFalse()
        ->and($page['preview'])->toBeNull();

    $query = http_build_query(['file' => $token, 'name' => 'extracto.csv', 'mapping' => STATEMENT_SPLIT]);
    $preview = ($this->props)(($this->base)().'/nuevo?'.$query, 'condominium/billing/bank-statements/create')['preview'];
    expect($preview['count'])->toBe(4)
        ->and($preview['errors'])->toBe([])
        ->and($preview['credits'])->toBe(35_000)
        ->and($preview['debits'])->toBe(14_050)
        ->and($preview['lines'][0])->toMatchArray(['row' => 5, 'posted_on' => '2026-12-02', 'description' => 'Depósito A-101', 'reference' => 'DEP-1', 'amount' => 35_000, 'balance' => 135_000]);

    // Una columna equivocada se ve en la vista previa, sin importar nada.
    $query = http_build_query(['file' => $token, 'mapping' => [...STATEMENT_SPLIT, 'date' => 'B']]);
    $wrong = ($this->props)(($this->base)().'/nuevo?'.$query, 'condominium/billing/bank-statements/create')['preview'];
    expect($wrong['count'])->toBe(0)->and($wrong['errors'])->not->toBe([]);
    expect(($this->in)(fn () => BankStatement::query()->count()))->toBe(0);
});

it('importa el extracto con los saldos de la columna, guarda las columnas y mueve el archivo', function () {
    $token = ($this->upload)(($this->csv)(statementCsv()));
    $response = ($this->import)($token)->assertSessionHasNoErrors();

    $statement = ($this->in)(fn () => BankStatement::query()->sole());
    $response->assertRedirect('/condominio/cobranza/cajas/extractos/'.$statement->id);
    expect($statement->only(['opening_balance', 'closing_balance', 'movements_total', 'rows_read', 'duplicates', 'file_name']))->toBe([
        'opening_balance' => 100_000, 'closing_balance' => 120_950, 'movements_total' => 20_950, 'rows_read' => 4, 'duplicates' => 0, 'file_name' => 'extracto.csv',
    ])
        ->and($statement->period_from->toDateString())->toBe('2026-12-02')
        ->and($statement->period_to->toDateString())->toBe('2026-12-05');

    // Las dos comisiones iguales del mismo día son dos líneas.
    expect(($this->lines)()->map->only(['amount', 'occurrence', 'status'])->all())->toBe([
        ['amount' => 35_000, 'occurrence' => 1, 'status' => 'pending'],
        ['amount' => -12_050, 'occurrence' => 1, 'status' => 'pending'],
        ['amount' => -1_000, 'occurrence' => 1, 'status' => 'pending'],
        ['amount' => -1_000, 'occurrence' => 2, 'status' => 'pending'],
    ]);

    Storage::disk('local')->assertMissing('statements/'.$this->condominium->id.'/pending/'.$token);
    Storage::disk('local')->assertExists($statement->file_path);
    expect($this->bank->fresh()->statement_mapping)->toMatchArray(['first_row' => 4, 'date' => 'A', 'debit' => 'D', 'credit' => 'E', 'balance' => 'F']);

    // La próxima vez aparecen las columnas guardadas.
    $again = ($this->upload)(($this->csv)(statementCsv()));
    $page = ($this->props)(($this->base)().'/nuevo?file='.$again, 'condominium/billing/bank-statements/create');
    expect($page['saved'])->toBeTrue()->and($page['mapping'])->toMatchArray(['description' => 'B', 'reference' => 'C']);

    $show = ($this->props)('/condominio/cobranza/cajas/extractos/'.$statement->id, 'condominium/billing/bank-statements/show');
    expect($show['statement'])->toMatchArray(['file_difference' => 0, 'system_balance' => null])
        ->and($show['lines'])->toHaveCount(4)
        ->and($show['can']['delete'])->toBeTrue();

    $index = ($this->props)(($this->base)(), 'condominium/billing/bank-statements/index');
    expect($index['statements'])->toHaveCount(1)
        ->and($index['statements'][0])->toMatchArray(['lines' => 4, 'imported_by' => 'Rosa Mamani'])
        ->and($index['can']['import'])->toBeTrue();
});

it('no repite las líneas de un extracto que se pisa con otro', function () {
    ($this->import)(($this->upload)(($this->csv)(statementCsv())))->assertSessionHasNoErrors();

    $next = implode("\n", [
        'Fecha;Descripción;Referencia;Débito;Crédito;Saldo',
        '05/12/2026;Pago luz;CH-9;120,50;;1.229,50',
        '05/12/2026;COMISIÓN ;;10,00;;1.219,50',
        '05/12/2026;Comisión;;10,00;;1.209,50',
        '05/12/2026;Comisión;;10,00;;1.199,50',
        '08/12/2026;Depósito B-202;DEP-2;;200,00;1.399,50',
    ]);
    ($this->import)(($this->upload)(($this->csv)($next)), [...STATEMENT_SPLIT, 'first_row' => 2])->assertSessionHasNoErrors();

    $second = ($this->in)(fn () => BankStatement::query()->latest('id')->first());
    // Se leen 5; la luz y las dos primeras comisiones ya estaban (mayúsculas y espacios no cuentan).
    expect($second->only(['rows_read', 'duplicates']))->toBe(['rows_read' => 5, 'duplicates' => 3])
        ->and(($this->in)(fn () => $second->lines()->orderBy('row')->get()->map->only(['amount', 'occurrence'])->all()))->toBe([
            ['amount' => -1_000, 'occurrence' => 3],
            ['amount' => 20_000, 'occurrence' => 1],
        ]);

    // Todo repetido: no se crea nada.
    ($this->import)(($this->upload)(($this->csv)(statementCsv())))->assertSessionHasErrors('file');
    expect(($this->in)(fn () => BankStatement::query()->count()))->toBe(2);
});

it('lee montos con signo de un Excel, con paréntesis y del más nuevo al más viejo', function () {
    $sheet = new Spreadsheet;
    $sheet->getActiveSheet()->fromArray([
        ['Fecha', 'Concepto', 'Importe', 'Saldo'],
        ['10/12/2026', 'Transferencia recibida', '500.00', '2,380.00'],
        ['09/12/2026', 'Débito automático', '(120.00)', '1,880.00'],
        ['08/12/2026', 'Retiro', '1,000.00-', '2,000.00'],
    ]);
    $path = tempnam(sys_get_temp_dir(), 'co1').'.xlsx';
    (new Xlsx($sheet))->save($path);
    $token = ($this->upload)(new UploadedFile($path, 'movimientos.xlsx', null, null, true));

    $mapping = ['first_row' => 2, 'date' => 'A', 'description' => 'B', 'amounts' => 'signed', 'amount' => 'C', 'balance' => 'D', 'decimal' => '.'];
    ($this->import)($token, $mapping)->assertSessionHasNoErrors();

    $statement = ($this->in)(fn () => BankStatement::query()->sole());
    expect($statement->only(['opening_balance', 'closing_balance', 'movements_total']))->toBe(['opening_balance' => 300_000, 'closing_balance' => 238_000, 'movements_total' => -62_000])
        ->and(($this->lines)()->pluck('amount')->all())->toBe([-100_000, -12_000, 50_000]);
});

it('sin columna de saldo pide los saldos del extracto', function () {
    $token = ($this->upload)(($this->csv)(statementCsv()));
    $mapping = [...STATEMENT_SPLIT, 'balance' => ''];

    ($this->import)($token, $mapping)->assertSessionHasErrors('closing_balance');
    ($this->import)($token, $mapping, ['opening_balance' => '1000', 'closing_balance' => 'mil'])->assertSessionHasErrors('closing_balance');
    ($this->import)($token, $mapping, ['opening_balance' => '1000', 'closing_balance' => '1209,50'])->assertSessionHasNoErrors();

    expect(($this->in)(fn () => BankStatement::query()->sole())->only(['opening_balance', 'closing_balance']))->toBe(['opening_balance' => 100_000, 'closing_balance' => 120_950]);
});

it('con una fila que no se lee no importa nada', function () {
    $csv = str_replace('120,50;', 'ciento veinte;', statementCsv());
    $token = ($this->upload)(($this->csv)($csv));

    ($this->import)($token)->assertSessionHasErrors(['rows' => 'Fila 6: un monto no se puede leer.']);
    ($this->import)($token, [...STATEMENT_SPLIT, 'debit' => 'A'])->assertSessionHasErrors('mapping.date');
    ($this->import)($token, [...STATEMENT_SPLIT, 'date' => 'Z9'])->assertSessionHasErrors('mapping.date');
    ($this->import)('../../otro.csv')->assertSessionHasErrors('file');

    expect(($this->in)(fn () => BankStatement::query()->count()))->toBe(0)
        ->and($this->bank->fresh()->statement_mapping)->toBeNull();
});

it('compara el saldo final con el del sistema y borra el extracto con su archivo', function () {
    ($this->in)(fn () => $this->bank->update(['opening_balance' => 100_000, 'opening_on' => '2026-12-01']));
    ($this->import)(($this->upload)(($this->csv)(statementCsv())))->assertSessionHasNoErrors();
    $statement = ($this->in)(fn () => BankStatement::query()->sole());

    $show = ($this->props)('/condominio/cobranza/cajas/extractos/'.$statement->id, 'condominium/billing/bank-statements/show');
    expect($show['statement']['system_balance'])->toBe(100_000);

    ($this->as)()->get('/condominio/cobranza/cajas/extractos/'.$statement->id.'/archivo')->assertOk()->assertDownload('extracto.csv');

    ($this->as)()->delete('/condominio/cobranza/cajas/extractos/'.$statement->id)->assertRedirect(($this->base)());
    expect(($this->in)(fn () => BankStatement::query()->count()))->toBe(0)
        ->and(($this->in)(fn () => BankStatementLine::query()->count()))->toBe(0);
    Storage::disk('local')->assertMissing($statement->file_path);
});

it('no borra un extracto con líneas ya trabajadas', function () {
    ($this->import)(($this->upload)(($this->csv)(statementCsv())))->assertSessionHasNoErrors();
    $statement = ($this->in)(fn () => BankStatement::query()->sole());
    ($this->in)(fn () => BankStatementLine::query()->limit(1)->update(['status' => 'matched']));

    expect(($this->props)('/condominio/cobranza/cajas/extractos/'.$statement->id, 'condominium/billing/bank-statements/show')['can']['delete'])->toBeFalse();
    ($this->as)()->delete('/condominio/cobranza/cajas/extractos/'.$statement->id)->assertSessionHasErrors();
    expect(($this->in)(fn () => BankStatement::query()->count()))->toBe(1);
});

it('solo hay extractos de cuentas bancarias activas', function () {
    $cash = ($this->in)(fn () => Treasuries::cash());
    ($this->as)()->get(($this->base)($cash))->assertNotFound();
    ($this->as)()->post(($this->base)($cash).'/archivo', ['file' => ($this->csv)(statementCsv())])->assertSessionHasErrors('file');

    ($this->in)(fn () => $this->bank->update(['is_active' => false]));
    expect(($this->props)(($this->base)(), 'condominium/billing/bank-statements/index')['can']['import'])->toBeFalse();
    ($this->as)()->post(($this->base)().'/archivo', ['file' => ($this->csv)(statementCsv())])->assertSessionHasErrors('file');

    ($this->as)()->post(($this->base)().'/archivo', ['file' => UploadedFile::fake()->create('extracto.pdf', 10)])->assertSessionHasErrors('file');
});

it('el directorio mira, el resto no entra y otro condominio no se ve', function () {
    ($this->import)(($this->upload)(($this->csv)(statementCsv())))->assertSessionHasNoErrors();
    $statement = ($this->in)(fn () => BankStatement::query()->sole());

    $board = ($this->props)(($this->base)(), 'condominium/billing/bank-statements/index', CondominiumRole::Board);
    expect($board['can']['import'])->toBeFalse();
    expect(($this->props)('/condominio/cobranza/cajas/extractos/'.$statement->id, 'condominium/billing/bank-statements/show', CondominiumRole::Board)['can']['delete'])->toBeFalse();
    ($this->as)(CondominiumRole::Board)->post(($this->base)().'/archivo', ['file' => ($this->csv)(statementCsv())])->assertForbidden();
    ($this->as)(CondominiumRole::Board)->delete('/condominio/cobranza/cajas/extractos/'.$statement->id)->assertForbidden();

    foreach ([CondominiumRole::Owner, CondominiumRole::Guard] as $role) {
        ($this->as)($role)->get(($this->base)())->assertForbidden();
        ($this->as)($role)->get('/condominio/cobranza/cajas/extractos/'.$statement->id)->assertForbidden();
    }

    $other = Condominium::factory()->create();
    $foreign = app(TenantContext::class)->run($other->id, fn () => Treasury::query()->create(['kind' => 'bank', 'name' => 'Ajena', 'is_active' => true]));
    ($this->as)()->get(($this->base)($foreign))->assertNotFound();
});
