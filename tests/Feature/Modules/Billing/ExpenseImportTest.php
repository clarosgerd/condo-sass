<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterExpense;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Exports\ExpenseImportDataSheet;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Supplier;
use App\Modules\Billing\Support\ExpenseImportColumns;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;
use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;

/*
 * EG2 (EGR-05): carga de egresos por plantilla.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->accountant = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $this->accountant, CondominiumRole::Accountant);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->services, $this->maintenance, $this->light] = ($this->inCondo)(fn () => [
        Account::factory()->create(['code' => 'SERV', 'name' => 'Servicios básicos', 'type' => AccountType::Expense]),
        Account::factory()->create(['code' => 'MANT', 'name' => 'Mantenimiento', 'type' => AccountType::Expense]),
        Supplier::query()->create(['name' => 'Electricidad del Valle', 'nit' => '1000000017']),
        Account::factory()->create(['code' => 'VIEJA', 'name' => 'Cuenta cerrada', 'type' => AccountType::Expense, 'is_active' => false]),
        Supplier::query()->create(['name' => 'Ya no trabaja', 'is_active' => false]),
    ]);

    $this->row = fn (array $data = []) => [
        'spent_on' => '08/12/2026', 'account' => 'SERV', 'description' => 'Luz de noviembre', 'amount' => '385.50',
        'method' => 'Transferencia', 'supplier' => 'Electricidad del Valle', ...$data,
    ];
});

/**
 * Arma un .xlsx con los encabezados de la plantilla de egresos y estas filas.
 *
 * @param  list<array<string, string|int|float|null>>  $rows
 */
function expenseImportFile(array $rows, string $name = 'egresos.xlsx'): UploadedFile
{
    $keys = array_keys(ExpenseImportColumns::COLUMNS);
    $data = array_map(fn (array $row) => array_map(fn (string $key) => $row[$key] ?? null, $keys), $rows);
    $type = str_ends_with($name, '.csv') ? ExcelType::CSV : ExcelType::XLSX;

    return UploadedFile::fake()->createWithContent($name, Excel::raw(new ExpenseImportDataSheet($data), $type));
}

function expenseImportReport(): mixed
{
    return Arr::get(session()->get(SessionKey::FLASH_DATA, []), 'expenseImportResult.report');
}

it('registra cada fila como un egreso, con su factura y quien lo cargó', function () {
    $rows = [
        ($this->row)(['reference' => 'TRX-1', 'invoice_number' => '1234', 'invoice_nit' => '1000000017', 'invoice_authorization' => 'CUF-1']),
        ($this->row)(['spent_on' => '2026-11-17', 'account' => 'mant', 'description' => 'Cambio de foco', 'amount' => '45', 'method' => 'efectivo', 'supplier' => null]),
        ($this->row)(['spent_on' => '2026-10-05', 'description' => 'Luz de octubre', 'amount' => 1250.4, 'method' => 'cheque', 'supplier' => 'electricidad del valle']),
    ];

    $this->actingAs($this->accountant)->post('/condominio/cobranza/egresos/importar', ['file' => expenseImportFile($rows)])
        ->assertRedirect('/condominio/cobranza/egresos/importar')
        ->assertInertiaFlash('expenseImportResult.created', 3)
        ->assertInertiaFlash('expenseImportResult.rows_failed', 0)
        ->assertInertiaFlash('expenseImportResult.report', null);

    $expenses = ($this->inCondo)(fn () => Expense::query()->orderBy('number')->get());
    expect($expenses)->toHaveCount(3)
        ->and($expenses[0]->label())->toBe('E-0001')
        ->and($expenses[0]->spent_on->toDateString())->toBe('2026-12-08')
        ->and($expenses[0]->account_id)->toBe($this->services->id)
        ->and($expenses[0]->supplier_id)->toBe($this->light->id)
        ->and($expenses[0]->amount)->toBe(38_550)
        ->and($expenses[0]->method)->toBe(ExpenseMethod::Transfer)
        ->and($expenses[0]->reference)->toBe('TRX-1')
        ->and($expenses[0]->invoice_number)->toBe('1234')
        ->and($expenses[0]->invoice_nit)->toBe('1000000017')
        ->and($expenses[0]->invoice_authorization)->toBe('CUF-1')
        ->and($expenses[0]->recorded_by)->toBe($this->accountant->id)
        ->and($expenses[1]->account_id)->toBe($this->maintenance->id)
        ->and($expenses[1]->supplier_id)->toBeNull()
        ->and($expenses[1]->method)->toBe(ExpenseMethod::Cash)
        ->and($expenses[2]->method)->toBe(ExpenseMethod::Check)
        ->and($expenses[2]->amount)->toBe(125_040)
        ->and($expenses[2]->supplier_id)->toBe($this->light->id);
});

it('importa las válidas y devuelve las inválidas con su motivo', function () {
    $rows = [
        ($this->row)(),
        ($this->row)(['spent_on' => '17/12/2026']),
        ($this->row)(['spent_on' => '31/02/2026']),
        ($this->row)(['account' => 'EXPEN']),
        ($this->row)(['account' => 'VIEJA']),
        ($this->row)(['account' => 'NOEXISTE']),
        ($this->row)(['supplier' => 'Ya no trabaja']),
        ($this->row)(['supplier' => 'Otra empresa']),
        ($this->row)(['amount' => '0']),
        ($this->row)(['method' => 'Bitcoin']),
        ($this->row)(['invoice_nit' => '12-34']),
        ($this->row)(['description' => '']),
        // RE7: con factura, solo números y con autorización.
        ($this->row)(['invoice_number' => 'F-12', 'invoice_authorization' => 'CUF-1']),
        ($this->row)(['invoice_number' => '12']),
    ];

    $this->actingAs($this->accountant)->post('/condominio/cobranza/egresos/importar', ['file' => expenseImportFile($rows)])
        ->assertInertiaFlash('expenseImportResult.created', 1)
        ->assertInertiaFlash('expenseImportResult.amount', 38_550)
        ->assertInertiaFlash('expenseImportResult.rows_failed', 13)
        ->assertInertiaFlash('expenseImportResult.errors.0.row', 3)
        ->assertInertiaFlash('expenseImportResult.errors.0.messages.0', 'La fecha no puede ser futura.')
        ->assertInertiaFlash('expenseImportResult.errors.1.messages.0', 'La fecha tiene que ser una fecha, como 05/12/2026.')
        ->assertInertiaFlash('expenseImportResult.errors.2.messages.0', 'No hay una cuenta de egreso activa con el código EXPEN.')
        ->assertInertiaFlash('expenseImportResult.errors.3.messages.0', 'No hay una cuenta de egreso activa con el código VIEJA.')
        ->assertInertiaFlash('expenseImportResult.errors.4.messages.0', 'No hay una cuenta de egreso activa con el código NOEXISTE.')
        ->assertInertiaFlash('expenseImportResult.errors.5.messages.0', 'No hay un proveedor activo «Ya no trabaja»: cargalo en Proveedores o dejá la celda vacía.')
        ->assertInertiaFlash('expenseImportResult.errors.6.code', 'Luz de noviembre')
        ->assertInertiaFlash('expenseImportResult.errors.7.messages.0', 'El monto tiene que ser mayor que cero.')
        ->assertInertiaFlash('expenseImportResult.errors.8.messages.0', 'La forma de pago tiene que ser Efectivo, Transferencia, Cheque o QR.')
        ->assertInertiaFlash('expenseImportResult.errors.9.messages.0', 'El NIT lleva solo números.')
        ->assertInertiaFlash('expenseImportResult.errors.11.messages.0', 'El número de factura lleva solo números, sin letras ni guiones.')
        ->assertInertiaFlash('expenseImportResult.errors.12.messages.0', 'Con factura, el código de autorización o CUF es obligatorio.');

    $report = expenseImportReport();
    expect($report)->toBeString();

    // El reporte se baja en Excel y se puede volver a subir tal cual.
    $download = $this->actingAs($this->accountant)->get("/condominio/cobranza/egresos/importar/errores/{$report}")
        ->assertOk()->assertDownload('errores-egresos.xlsx');
    $path = $download->baseResponse->getFile()->getPathname();
    $sheet = Excel::toArray(new class implements Import {}, $path, null, ExcelType::XLSX)[0];

    expect($sheet[0])->toBe(['Fila', ...array_values(ExpenseImportColumns::COLUMNS), 'Errores'])
        ->and($sheet)->toHaveCount(14)
        ->and($sheet[1][0])->toBe(3);

    $this->actingAs($this->accountant)
        ->post('/condominio/cobranza/egresos/importar', ['file' => UploadedFile::fake()->createWithContent('errores.xlsx', (string) file_get_contents($path))])
        ->assertInertiaFlash('expenseImportResult.rows_failed', 13)
        ->assertInertiaFlash('expenseImportResult.created', 0);
});

it('no duplica: ni lo ya registrado ni filas repetidas del archivo', function () {
    ($this->inCondo)(fn () => app(RegisterExpense::class)->handle([
        'account_id' => $this->services->id, 'spent_on' => CarbonImmutable::parse('2026-12-08'), 'description' => 'Luz de noviembre',
        'amount' => 38_550, 'method' => ExpenseMethod::Transfer,
    ]));

    $rows = [
        ($this->row)(['description' => 'LUZ DE NOVIEMBRE']),
        ($this->row)(['description' => 'Agua', 'amount' => '120']),
        ($this->row)(['description' => 'Agua', 'amount' => '120', 'method' => 'Efectivo']),
        ($this->row)(['description' => 'Agua', 'amount' => '121']),
    ];

    $this->actingAs($this->accountant)->post('/condominio/cobranza/egresos/importar', ['file' => expenseImportFile($rows)])
        ->assertInertiaFlash('expenseImportResult.created', 2)
        ->assertInertiaFlash('expenseImportResult.errors.0.row', 2)
        ->assertInertiaFlash('expenseImportResult.errors.0.messages.0', 'Ya está registrado: E-0001.')
        ->assertInertiaFlash('expenseImportResult.errors.1.row', 4)
        ->assertInertiaFlash('expenseImportResult.errors.1.messages.0', 'Es igual a la fila 3.');

    // Volver a subir el mismo archivo no carga nada.
    $this->actingAs($this->accountant)->post('/condominio/cobranza/egresos/importar', ['file' => expenseImportFile($rows)])
        ->assertInertiaFlash('expenseImportResult.created', 0)
        ->assertInertiaFlash('expenseImportResult.rows_failed', 4);

    expect(($this->inCondo)(fn () => Expense::query()->count()))->toBe(3);
});

it('lee CSV y fechas de Excel, y avisa si falta la columna de fecha', function () {
    $this->actingAs($this->accountant)->post('/condominio/cobranza/egresos/importar', ['file' => expenseImportFile([($this->row)()], 'egresos.csv')])
        ->assertInertiaFlash('expenseImportResult.created', 1);

    // 46000 es el 09/12/2025 en fecha de Excel.
    $this->actingAs($this->accountant)->post('/condominio/cobranza/egresos/importar', ['file' => expenseImportFile([($this->row)(['spent_on' => 46000, 'description' => 'Del año pasado'])])])
        ->assertInertiaFlash('expenseImportResult.created', 1);
    expect(($this->inCondo)(fn () => Expense::query()->where('description', 'Del año pasado')->sole()->spent_on->toDateString()))->toBe('2025-12-09');

    $noDate = UploadedFile::fake()->createWithContent('x.csv', "Cuenta,Detalle,Monto\nSERV,Luz,10\n");
    $this->actingAs($this->accountant)->post('/condominio/cobranza/egresos/importar', ['file' => $noDate])
        ->assertSessionHasErrors('file');
});

it('la plantilla coincide con el importador y trae las cuentas y los proveedores', function () {
    $response = $this->actingAs($this->accountant)->get('/condominio/cobranza/egresos/importar/plantilla')
        ->assertOk()->assertDownload('plantilla-egresos.xlsx');
    $sheets = Excel::toArray(new class implements Import {}, $response->baseResponse->getFile()->getPathname(), null, ExcelType::XLSX);

    expect($sheets)->toHaveCount(2)
        ->and(array_map(ExpenseImportColumns::keyFor(...), $sheets[0][0]))->toBe(array_keys(ExpenseImportColumns::COLUMNS));

    $instructions = array_map(fn (array $row) => $row[0], $sheets[1]);
    expect($instructions)->toContain('Cuentas de egreso', 'MANT', 'SERV', 'Proveedores', 'Electricidad del Valle')
        ->not->toContain('VIEJA', 'EXPEN', 'Ya no trabaja');
});

it('importar es de quien gestiona la cobranza; el directorio no', function () {
    $board = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $board, CondominiumRole::Board);

    $this->actingAs($board)->get('/condominio/cobranza/egresos/importar')->assertForbidden();
    $this->actingAs($board)->get('/condominio/cobranza/egresos/importar/plantilla')->assertForbidden();
    $this->actingAs($board)->post('/condominio/cobranza/egresos/importar', ['file' => expenseImportFile([($this->row)()])])->assertForbidden();
    $this->actingAs($board)->get('/condominio/cobranza/egresos')
        ->assertInertia(fn (Assert $page) => $page->where('can.import', false)->where('can.fixed', true));

    $this->actingAs($this->accountant)->get('/condominio/cobranza/egresos/importar')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('condominium/billing/expenses/import')->where('maxRows', 500));
    $this->actingAs($this->accountant)->get('/condominio/cobranza/egresos')
        ->assertInertia(fn (Assert $page) => $page->where('can.import', true));
});

it('solo usa las cuentas y proveedores del condominio activo; el reporte es de quien importó', function () {
    $other = Condominium::factory()->create();
    app(EnsureSystemAccounts::class)->handle($other->id);
    $this->tenant->run($other->id, function () {
        Account::factory()->create(['code' => 'AJENA', 'type' => AccountType::Expense]);
        Supplier::query()->create(['name' => 'Proveedor ajeno']);
    });

    $this->actingAs($this->accountant)->post('/condominio/cobranza/egresos/importar', ['file' => expenseImportFile([
        ($this->row)(['account' => 'AJENA']),
        ($this->row)(['supplier' => 'Proveedor ajeno']),
    ])])->assertInertiaFlash('expenseImportResult.rows_failed', 2);
    $report = expenseImportReport();

    $colleague = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $colleague, CondominiumRole::Accountant);
    $this->actingAs($colleague)->get("/condominio/cobranza/egresos/importar/errores/{$report}")->assertNotFound();
});
