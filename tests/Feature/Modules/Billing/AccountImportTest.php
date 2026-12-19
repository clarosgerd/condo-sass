<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Exports\AccountImportDataSheet;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Support\AccountImportColumns;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;
use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;

/*
 * E2 (BIL-01): carga de cuentas por plantilla.
 */

beforeEach(function () {
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create();
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->accountant = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $this->accountant, CondominiumRole::Accountant);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);
});

/**
 * Arma un .xlsx con los encabezados de la plantilla de cuentas y estas filas.
 *
 * @param  list<array<string, string|int|float|null>>  $rows
 */
function accountImportFile(array $rows, string $name = 'cuentas.xlsx'): UploadedFile
{
    $keys = array_keys(AccountImportColumns::COLUMNS);
    $data = array_map(fn (array $row) => array_map(fn (string $key) => $row[$key] ?? null, $keys), $rows);
    $type = str_ends_with($name, '.csv') ? ExcelType::CSV : ExcelType::XLSX;

    return UploadedFile::fake()->createWithContent($name, Excel::raw(new AccountImportDataSheet($data), $type));
}

function accountImportReport(): mixed
{
    return Arr::get(session()->get(SessionKey::FLASH_DATA, []), 'accountImportResult.report');
}

it('importa cuentas con nombres en castellano', function () {
    $rows = [
        ['code' => 'extra', 'name' => 'Cuotas extraordinarias', 'type' => 'Ingreso', 'is_active' => 'Sí'],
        ['code' => 'AGUA', 'name' => 'Consumo de agua'],
        ['code' => 'MANT', 'name' => 'Mantenimiento', 'type' => 'egreso', 'is_active' => 'No'],
    ];

    $this->actingAs($this->accountant)->post('/condominio/cobranza/cuentas/importar', ['file' => accountImportFile($rows)])
        ->assertRedirect('/condominio/cobranza/cuentas/importar')
        ->assertInertiaFlash('accountImportResult.created', 3)
        ->assertInertiaFlash('accountImportResult.updated', 0)
        ->assertInertiaFlash('accountImportResult.rows_imported', 3)
        ->assertInertiaFlash('accountImportResult.rows_failed', 0)
        ->assertInertiaFlash('accountImportResult.report', null);

    ($this->inCondo)(function () {
        $agua = Account::query()->where('code', 'AGUA')->sole();
        $mant = Account::query()->where('code', 'MANT')->sole();

        expect(Account::query()->where('code', 'EXTRA')->sole()->name)->toBe('Cuotas extraordinarias')
            ->and($agua->type)->toBe(AccountType::Income)
            ->and($agua->is_active)->toBeTrue()
            ->and($agua->is_system)->toBeFalse()
            ->and($mant->type)->toBe(AccountType::Expense)
            ->and($mant->is_active)->toBeFalse();
    });
});

it('reimportar no duplica: actualiza lo que cambió y conserva lo vacío', function () {
    $rows = [['code' => 'AGUA', 'name' => 'Agua', 'type' => 'Egreso', 'is_active' => 'No']];
    $this->actingAs($this->accountant)->post('/condominio/cobranza/cuentas/importar', ['file' => accountImportFile($rows)]);

    $this->actingAs($this->accountant)->post('/condominio/cobranza/cuentas/importar', ['file' => accountImportFile($rows)])
        ->assertInertiaFlash('accountImportResult.created', 0)
        ->assertInertiaFlash('accountImportResult.updated', 0)
        ->assertInertiaFlash('accountImportResult.rows_imported', 1);

    $this->actingAs($this->accountant)->post('/condominio/cobranza/cuentas/importar', ['file' => accountImportFile([['code' => 'AGUA', 'name' => 'Consumo de agua']])])
        ->assertInertiaFlash('accountImportResult.updated', 1);

    ($this->inCondo)(function () {
        $agua = Account::query()->where('code', 'AGUA')->sole();

        expect(Account::query()->count())->toBe(2) // con EXPEN
            ->and($agua->name)->toBe('Consumo de agua')
            ->and($agua->type)->toBe(AccountType::Expense)
            ->and($agua->is_active)->toBeFalse();
    });
});

it('de una cuenta de sistema solo cambia el nombre', function () {
    $rows = [
        ['code' => 'EXPEN', 'name' => 'Expensas comunes', 'type' => 'Ingreso', 'is_active' => 'Sí'],
        ['code' => 'expen', 'name' => 'Otra vez'],
    ];

    $this->actingAs($this->accountant)->post('/condominio/cobranza/cuentas/importar', ['file' => accountImportFile($rows)])
        ->assertInertiaFlash('accountImportResult.updated', 1)
        ->assertInertiaFlash('accountImportResult.rows_failed', 1)
        ->assertInertiaFlash('accountImportResult.errors.0.messages.0', 'El código EXPEN ya está en la fila 2.');

    $this->actingAs($this->accountant)->post('/condominio/cobranza/cuentas/importar', ['file' => accountImportFile([
        ['code' => 'EXPEN', 'name' => 'Expensas', 'type' => 'Egreso'],
        ['code' => 'EXPEN', 'name' => 'Expensas', 'is_active' => 'No'],
    ])])
        ->assertInertiaFlash('accountImportResult.rows_failed', 2)
        ->assertInertiaFlash('accountImportResult.errors.0.messages.0', 'La cuenta EXPEN es del sistema: solo se le puede cambiar el nombre.');

    $expen = ($this->inCondo)(fn () => Account::query()->where('code', 'EXPEN')->sole());

    expect($expen->name)->toBe('Expensas comunes')
        ->and($expen->type)->toBe(AccountType::Income)
        ->and($expen->is_active)->toBeTrue()
        ->and($expen->is_system)->toBeTrue();
});

it('importa las filas válidas y devuelve las inválidas con su motivo', function () {
    $rows = [
        ['code' => 'AGUA', 'name' => 'Agua'],
        ['code' => '', 'name' => 'Sin código'],
        ['code' => 'MI CUENTA', 'name' => 'Con espacio'],
        ['code' => 'LUZ', 'name' => ''],
        ['code' => 'GAS', 'name' => 'Gas', 'type' => 'Transferencia'],
        ['code' => 'TEL', 'name' => 'Teléfono', 'is_active' => 'Quizás'],
    ];

    $this->actingAs($this->accountant)->post('/condominio/cobranza/cuentas/importar', ['file' => accountImportFile($rows)])
        ->assertInertiaFlash('accountImportResult.created', 1)
        ->assertInertiaFlash('accountImportResult.rows_failed', 5)
        ->assertInertiaFlash('accountImportResult.errors.0.row', 3)
        ->assertInertiaFlash('accountImportResult.errors.1.messages.0', 'El código lleva solo letras, números, guion o guion bajo, sin espacios.')
        ->assertInertiaFlash('accountImportResult.errors.3.code', 'GAS')
        ->assertInertiaFlash('accountImportResult.errors.3.messages.0', 'El tipo tiene que ser Ingreso o Egreso.')
        ->assertInertiaFlash('accountImportResult.errors.4.messages.0', '«Activa» tiene que ser Sí o No.');

    $report = accountImportReport();
    expect($report)->toBeString();

    // El reporte se baja en Excel y se puede volver a subir tal cual.
    $download = $this->actingAs($this->accountant)->get("/condominio/cobranza/cuentas/importar/errores/{$report}")->assertOk();
    $path = $download->baseResponse->getFile()->getPathname();
    $sheet = Excel::toArray(new class implements Import {}, $path, null, ExcelType::XLSX)[0];

    expect($sheet[0])->toBe(['Fila', 'Código', 'Nombre', 'Tipo', 'Activa', 'Errores'])
        ->and($sheet)->toHaveCount(6)
        ->and($sheet[1][0])->toBe(3);

    $this->actingAs($this->accountant)
        ->post('/condominio/cobranza/cuentas/importar', ['file' => UploadedFile::fake()->createWithContent('errores.xlsx', (string) file_get_contents($path))])
        ->assertInertiaFlash('accountImportResult.rows_failed', 5);
});

it('el reporte de errores es solo de quien importó, en su condominio', function () {
    $this->actingAs($this->accountant)->post('/condominio/cobranza/cuentas/importar', ['file' => accountImportFile([['code' => '', 'name' => 'X']])]);
    $report = accountImportReport();

    $admin = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $admin, CondominiumRole::Admin);
    $this->actingAs($admin)->get("/condominio/cobranza/cuentas/importar/errores/{$report}")->assertNotFound();

    $other = Condominium::factory()->create();
    app(AddMember::class)->handle($other, $this->accountant, CondominiumRole::Accountant);
    $this->actingAs($this->accountant)->post("/condominio/cambiar/{$other->id}");
    $this->actingAs($this->accountant)->get("/condominio/cobranza/cuentas/importar/errores/{$report}")->assertNotFound();
});

it('lee CSV y avisa si el archivo no sirve', function () {
    $this->actingAs($this->accountant)->post('/condominio/cobranza/cuentas/importar', ['file' => accountImportFile([['code' => 'AGUA', 'name' => 'Agua']], 'cuentas.csv')])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('accountImportResult.created', 1);

    $noCode = UploadedFile::fake()->createWithContent('x.csv', "Nombre,Tipo\nAgua,Ingreso\n");
    $this->actingAs($this->accountant)->post('/condominio/cobranza/cuentas/importar', ['file' => $noCode])
        ->assertSessionHasErrors(['file' => 'El archivo no tiene la columna «Código». Usá la plantilla.']);
});

it('la plantilla coincide con el importador y su ejemplo se importa', function () {
    $response = $this->actingAs($this->accountant)->get('/condominio/cobranza/cuentas/importar/plantilla')
        ->assertOk()->assertDownload('plantilla-cuentas.xlsx');
    $sheets = Excel::toArray(new class implements Import {}, $response->baseResponse->getFile()->getPathname(), null, ExcelType::XLSX);

    expect($sheets)->toHaveCount(2)
        ->and(array_map(AccountImportColumns::keyFor(...), $sheets[0][0]))->toBe(array_keys(AccountImportColumns::COLUMNS));

    $instructions = $sheets[1];
    $start = array_search(array_values(AccountImportColumns::COLUMNS), $instructions, true);
    $keys = array_keys(AccountImportColumns::COLUMNS);
    $rows = array_map(fn (array $row) => array_combine($keys, array_slice($row, 0, count($keys))), array_slice($instructions, (int) $start + 1, 2));

    $this->actingAs($this->accountant)->post('/condominio/cobranza/cuentas/importar', ['file' => accountImportFile($rows)])
        ->assertInertiaFlash('accountImportResult.rows_failed', 0)
        ->assertInertiaFlash('accountImportResult.created', 2);
});

it('importar es de quien gestiona la cobranza; el directorio no', function () {
    $board = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $board, CondominiumRole::Board);

    $this->actingAs($board)->get('/condominio/cobranza/cuentas/importar')->assertForbidden();
    $this->actingAs($board)->get('/condominio/cobranza/cuentas/importar/plantilla')->assertForbidden();
    $this->actingAs($board)->post('/condominio/cobranza/cuentas/importar', ['file' => accountImportFile([['code' => 'AGUA', 'name' => 'Agua']])])->assertForbidden();
    $this->actingAs($board)->get('/condominio/cobranza/cuentas')->assertInertia(fn (Assert $page) => $page->where('can.import', false));

    $this->actingAs($this->accountant)->get('/condominio/cobranza/cuentas/importar')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('condominium/billing/accounts/import')->where('maxRows', 500));
    $this->actingAs($this->accountant)->get('/condominio/cobranza/cuentas')->assertInertia(fn (Assert $page) => $page->where('can.import', true));
});

it('importar deja la auditoría de cada cuenta', function () {
    $this->actingAs($this->accountant)->post('/condominio/cobranza/cuentas/importar', ['file' => accountImportFile([['code' => 'AGUA', 'name' => 'Agua']])]);
    $agua = ($this->inCondo)(fn () => Account::query()->where('code', 'AGUA')->sole());

    expect(DB::table('activity_log')->where('subject_id', $agua->id)->where('subject_type', $agua->getMorphClass())->pluck('causer_id')->all())
        ->toBe([$this->accountant->id]);
});
