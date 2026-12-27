<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\EnsureAdministrationUnit;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Enums\ResidentRelation;
use App\Modules\Tenancy\Enums\UnitType;
use App\Modules\Tenancy\Exports\UnitImportDataSheet;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Modules\Tenancy\Support\UnitImportColumns;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Notification;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;
use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;

/*
 * C5/C6: importación de viviendas y residentes desde Excel, y su plantilla.
 */

beforeEach(function () {
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create();
    $this->admin = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $this->admin, CondominiumRole::Admin);
    app(EnsureAdministrationUnit::class)->handle($this->condominium);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);
});

/**
 * Arma un .xlsx con los encabezados de la plantilla y estas filas (clave interna → valor).
 *
 * @param  list<array<string, string|int|float|null>>  $rows
 */
function importFile(array $rows, string $name = 'viviendas.xlsx'): UploadedFile
{
    $keys = array_keys(UnitImportColumns::COLUMNS);
    $data = array_map(fn (array $row) => array_map(fn (string $key) => $row[$key] ?? null, $keys), $rows);
    $type = str_ends_with($name, '.csv') ? ExcelType::CSV : ExcelType::XLSX;

    return UploadedFile::fake()->createWithContent($name, Excel::raw(new UnitImportDataSheet($data), $type));
}

/** Id del reporte de errores de la última importación. */
function importReport(): mixed
{
    return Arr::get(session()->get(SessionKey::FLASH_DATA, []), 'importResult.report');
}

function importRows(): array
{
    return [
        ['code' => 'a-101', 'block' => 'A', 'floor' => '1', 'type' => 'Vivienda', 'aliquot' => '1,25', 'area_m2' => 85.5, 'is_active' => 'Sí',
            'resident_name' => 'Ana Pérez', 'resident_email' => 'Ana@Ejemplo.bo', 'relation' => 'Propietario', 'is_primary' => 'Sí', 'is_billing_contact' => 'x', 'since' => '01/03/2024'],
        ['code' => 'A-101', 'resident_name' => 'Luis Pérez', 'resident_email' => 'luis@ejemplo.bo', 'relation' => 'familiar'],
        ['code' => 'L-1', 'floor' => 'PB', 'type' => 'Comercial', 'aliquot' => 0.8],
        ['code' => '002', 'type' => 'Área común', 'is_active' => 'No'],
    ];
}

it('importa viviendas y residentes, con nombres en castellano y celdas de Excel', function () {
    $this->actingAs($this->admin)->post('/condominio/viviendas/importar', ['file' => importFile(importRows())])
        ->assertRedirect('/condominio/viviendas/importar')
        ->assertInertiaFlash('importResult.units_created', 3)
        ->assertInertiaFlash('importResult.residents_added', 2)
        ->assertInertiaFlash('importResult.rows_imported', 4)
        ->assertInertiaFlash('importResult.rows_failed', 0)
        ->assertInertiaFlash('importResult.report', null);

    ($this->inCondo)(function () {
        $a101 = Unit::query()->where('code', 'A-101')->sole();
        $ana = UnitResident::query()->whereRelation('user', 'email', 'ana@ejemplo.bo')->sole();
        $luis = UnitResident::query()->whereRelation('user', 'email', 'luis@ejemplo.bo')->sole();

        expect($a101->aliquot)->toBe('1.25000')
            ->and($a101->area_m2)->toBe('85.50')
            ->and($a101->type)->toBe(UnitType::Dwelling)
            ->and(Unit::query()->where('code', 'L-1')->sole()->type)->toBe(UnitType::Commercial)
            ->and(Unit::query()->where('code', '002')->sole()->is_active)->toBeFalse()
            ->and($ana->unit_id)->toBe($a101->id)
            ->and($ana->relation)->toBe(ResidentRelation::Owner)
            ->and($ana->is_primary)->toBeTrue()
            ->and($ana->is_billing_contact)->toBeTrue()
            ->and($ana->since?->toDateString())->toBe('2024-03-01')
            ->and($luis->relation)->toBe(ResidentRelation::Family)
            ->and($luis->is_primary)->toBeFalse();
    });

    // El residente recibe su rol en el condominio, sin correo.
    expect(($this->inCondo)(fn () => User::query()->where('email', 'ana@ejemplo.bo')->sole()->roles()->pluck('name')->all()))->toBe(['owner']);
});

it('reimportar no duplica: actualiza lo que cambió', function () {
    Notification::fake();

    $this->actingAs($this->admin)->post('/condominio/viviendas/importar', ['file' => importFile(importRows())]);

    $this->actingAs($this->admin)->post('/condominio/viviendas/importar', ['file' => importFile(importRows())])
        ->assertInertiaFlash('importResult.units_created', 0)
        ->assertInertiaFlash('importResult.units_updated', 0)
        ->assertInertiaFlash('importResult.residents_added', 0)
        ->assertInertiaFlash('importResult.residents_updated', 0);

    $changed = importRows();
    $changed[0]['block'] = 'B';
    $changed[1]['relation'] = 'Inquilino';

    $this->actingAs($this->admin)->post('/condominio/viviendas/importar', ['file' => importFile($changed)])
        ->assertInertiaFlash('importResult.units_updated', 1)
        ->assertInertiaFlash('importResult.residents_updated', 1);

    ($this->inCondo)(function () {
        expect(Unit::query()->count())->toBe(4) // con la Administración
            ->and(UnitResident::query()->count())->toBe(2)
            ->and(Unit::query()->where('code', 'A-101')->sole()->block)->toBe('B')
            ->and(UnitResident::query()->whereRelation('user', 'email', 'luis@ejemplo.bo')->sole()->relation)->toBe(ResidentRelation::Tenant);
    });

    Notification::assertNothingSent();
});

it('importa las filas válidas y devuelve las inválidas con su motivo', function () {
    $rows = [
        ['code' => 'A-101'],
        ['code' => '', 'block' => 'A'],
        ['code' => 'A-102', 'type' => 'Castillo'],
        ['code' => 'A-103', 'resident_name' => 'Sin correo', 'relation' => 'Propietario'],
        ['code' => 'A-104', 'resident_email' => 'no-es-correo', 'resident_name' => 'X', 'relation' => 'Propietario'],
        ['code' => 'A-105', 'aliquot' => '150', 'since' => '31/02/2024'],
        ['code' => 'adm'],
        ['code' => 'A-106', 'type' => 'administration'],
    ];

    $this->actingAs($this->admin)->post('/condominio/viviendas/importar', ['file' => importFile($rows)])
        ->assertInertiaFlash('importResult.units_created', 1)
        ->assertInertiaFlash('importResult.rows_failed', 7)
        ->assertInertiaFlash('importResult.errors.0.row', 3)
        ->assertInertiaFlash('importResult.errors.1.messages.0', 'El tipo tiene que ser Vivienda, Área común o Comercial.')
        ->assertInertiaFlash('importResult.errors.5.code', 'adm')
        ->assertInertiaFlash('importResult.errors.5.messages.0', 'La unidad de administración no se importa.');

    $report = importReport();
    expect($report)->toBeString();

    // El reporte de errores se baja en Excel y se puede volver a subir tal cual.
    $download = $this->actingAs($this->admin)->get("/condominio/viviendas/importar/errores/{$report}")->assertOk();
    $path = $download->baseResponse->getFile()->getPathname();
    $sheet = Excel::toArray(new class implements Import {}, $path, null, ExcelType::XLSX)[0];

    expect($sheet[0][0])->toBe('Fila')
        ->and(end($sheet[0]))->toBe('Errores')
        ->and($sheet)->toHaveCount(8)
        ->and($sheet[1][0])->toBe(3);

    $this->actingAs($this->admin)
        ->post('/condominio/viviendas/importar', ['file' => UploadedFile::fake()->createWithContent('errores.xlsx', (string) file_get_contents($path))])
        ->assertInertiaFlash('importResult.rows_failed', 7);

    expect(($this->inCondo)(fn () => Unit::query()->where('code', 'A-101')->exists()))->toBeTrue();
});

it('el reporte de errores es solo de quien importó, en su condominio', function () {
    $this->actingAs($this->admin)->post('/condominio/viviendas/importar', ['file' => importFile([['code' => '']])]);
    $report = importReport();

    $otherAdmin = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $otherAdmin, CondominiumRole::Admin);
    $this->actingAs($otherAdmin)->get("/condominio/viviendas/importar/errores/{$report}")->assertNotFound();

    $other = Condominium::factory()->create();
    app(AddMember::class)->handle($other, $this->admin, CondominiumRole::Admin);
    $this->actingAs($this->admin)->post("/condominio/cambiar/{$other->id}");
    $this->actingAs($this->admin)->get("/condominio/viviendas/importar/errores/{$report}")->assertNotFound();
});

it('lee CSV y avisa si el archivo no sirve', function () {
    $this->actingAs($this->admin)->post('/condominio/viviendas/importar', ['file' => importFile([['code' => 'C-1']], 'viviendas.csv')])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('importResult.units_created', 1);

    $this->actingAs($this->admin)->post('/condominio/viviendas/importar', ['file' => UploadedFile::fake()->create('foto.png', 10)])
        ->assertSessionHasErrors(['file' => 'El archivo tiene que ser Excel (.xlsx, .xls) o CSV.']);

    $noCode = UploadedFile::fake()->createWithContent('x.csv', "Nombre,Correo\nAna,ana@ejemplo.bo\n");
    $this->actingAs($this->admin)->post('/condominio/viviendas/importar', ['file' => $noCode])
        ->assertSessionHasErrors(['file' => 'El archivo no tiene la columna «Código». Usá la plantilla.']);

    $empty = UploadedFile::fake()->createWithContent('x.csv', "Código,Bloque\n");
    $this->actingAs($this->admin)->post('/condominio/viviendas/importar', ['file' => $empty])
        ->assertSessionHasErrors(['file' => 'El archivo no tiene filas para importar.']);
});

it('la plantilla coincide con el importador', function () {
    $response = $this->actingAs($this->admin)->get('/condominio/viviendas/importar/plantilla')->assertOk()->assertDownload('plantilla-viviendas.xlsx');
    $sheets = Excel::toArray(new class implements Import {}, $response->baseResponse->getFile()->getPathname(), null, ExcelType::XLSX);

    expect($sheets)->toHaveCount(2)
        ->and($sheets[0])->toHaveCount(1)
        ->and(array_map(UnitImportColumns::keyFor(...), $sheets[0][0]))->toBe(array_keys(UnitImportColumns::COLUMNS));

    // El ejemplo de la hoja de instrucciones se importa sin errores.
    $instructions = $sheets[1];
    $start = array_search(array_values(UnitImportColumns::COLUMNS), $instructions, true);
    $example = array_slice($instructions, (int) $start + 1, 3);
    $keys = array_keys(UnitImportColumns::COLUMNS);
    $rows = array_map(fn (array $row) => array_combine($keys, array_slice($row, 0, count($keys))), $example);

    $this->actingAs($this->admin)->post('/condominio/viviendas/importar', ['file' => importFile($rows)])
        ->assertInertiaFlash('importResult.rows_failed', 0)
        ->assertInertiaFlash('importResult.units_created', 2)
        ->assertInertiaFlash('importResult.residents_added', 2);
});

it('importar es solo de la administración', function () {
    $board = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $board, CondominiumRole::Board);

    $this->actingAs($board)->get('/condominio/viviendas/importar')->assertForbidden();
    $this->actingAs($board)->get('/condominio/viviendas/importar/plantilla')->assertForbidden();
    $this->actingAs($board)->post('/condominio/viviendas/importar', ['file' => importFile([['code' => 'A-1']])])->assertForbidden();

    $this->actingAs($this->admin)->get('/condominio/viviendas/importar')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('condominium/units/import')->where('maxRows', 2000));
    $this->actingAs($this->admin)->get('/condominio/viviendas')
        ->assertInertia(fn (Assert $page) => $page->where('can.import', true));
});

it('WP1: importa el celular del residente y vacío no borra el que tenga', function () {
    $rows = importRows();
    $rows[0]['resident_phone'] = '712 345 67';

    $this->actingAs($this->admin)->post('/condominio/viviendas/importar', ['file' => importFile($rows)])
        ->assertInertiaFlash('importResult.residents_added', 2);

    expect(User::query()->where('email', 'ana@ejemplo.bo')->value('phone'))->toBe('+59171234567')
        ->and(User::query()->where('email', 'luis@ejemplo.bo')->value('phone'))->toBeNull();

    // Sin celular en el archivo, queda el que tenía; con otro, se actualiza.
    $this->actingAs($this->admin)->post('/condominio/viviendas/importar', ['file' => importFile(importRows())])
        ->assertInertiaFlash('importResult.residents_updated', 0);
    $rows[1]['resident_phone'] = '+591 7000 0001';
    $this->actingAs($this->admin)->post('/condominio/viviendas/importar', ['file' => importFile($rows)])
        ->assertInertiaFlash('importResult.residents_updated', 1);

    expect(User::query()->where('email', 'ana@ejemplo.bo')->value('phone'))->toBe('+59171234567')
        ->and(User::query()->where('email', 'luis@ejemplo.bo')->value('phone'))->toBe('+59170000001');

    // Un celular que no vale es un error de esa fila.
    $rows[0]['resident_phone'] = '12';
    $this->actingAs($this->admin)->post('/condominio/viviendas/importar', ['file' => importFile($rows)])
        ->assertInertiaFlash('importResult.rows_failed', 1);
});
