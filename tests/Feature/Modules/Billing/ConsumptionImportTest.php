<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Enums\LedgerDirection;
use App\Modules\Billing\Exports\ConsumptionImportDataSheet;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\ChargeBatch;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Billing\Models\MeterReading;
use App\Modules\Billing\Support\ConsumptionImportColumns;
use App\Modules\Billing\Support\Reading;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Enums\UnitType;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;
use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;

/*
 * F4 (BIL-05): consumos (agua) por plantilla: una fila por vivienda con su monto o sus lecturas,
 * con errores por fila.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    // SP4: cargar consumos es de los planes con servicios.
    $this->condominium->organization->update(['plan_id' => Plan::query()->where('name', 'Profesional')->value('id')]);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->a101, $this->a102, $this->a103] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101']),
        Unit::factory()->create(['code' => 'A-102']),
        Unit::factory()->create(['code' => 'A-103']),
    ]);
    ($this->inCondo)(fn () => Unit::factory()->create(['code' => 'PISCINA', 'type' => UnitType::Common]));
    $this->water = ($this->inCondo)(fn () => Account::factory()->create(['code' => 'AGUA', 'name' => 'Consumo de agua', 'due_day' => 15]));

    $this->accountant = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $this->accountant, CondominiumRole::Accountant);
    $this->as = fn (?User $user = null) => $this->actingAs($user ?? $this->accountant)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);

    $this->upload = fn (array $rows, array $extra = []) => ($this->as)()->post('/condominio/cobranza/cargos/consumos', [
        'file' => consumptionFile($rows), 'account_id' => $this->water->id, 'period' => '2026-12', ...$extra,
    ]);
});

/**
 * Arma un .xlsx con los encabezados de la plantilla de consumos y estas filas.
 *
 * @param  list<array<string, string|int|float|null>>  $rows
 */
function consumptionFile(array $rows): UploadedFile
{
    $keys = array_keys(ConsumptionImportColumns::COLUMNS);
    $data = array_map(fn (array $row) => array_map(fn (string $key) => $row[$key] ?? null, $keys), $rows);

    return UploadedFile::fake()->createWithContent('consumos.xlsx', Excel::raw(new ConsumptionImportDataSheet($data), ExcelType::XLSX));
}

function consumptionResult(string $key): mixed
{
    return Arr::get(session()->get(SessionKey::FLASH_DATA, []), "consumptionImportResult.{$key}");
}

it('lee lecturas en milésimas y calcula el monto sin float', function (mixed $cell, int|false|null $expected) {
    expect(Reading::parse($cell))->toBe($expected);
})->with([
    'entero' => ['1250', 1_250_000],
    'coma' => ['1250,5', 1_250_500],
    'tres decimales' => ['10.125', 10_125],
    'float de Excel' => [12.300000000001, 12_300],
    'vacía' => ['', null],
    'texto' => ['doce', false],
    'negativa' => ['-3', false],
]);

it('redondea el monto del consumo al centavo', function () {
    // 1,001 m³ × Bs. 8,20 = Bs. 8,2082 → Bs. 8,21; 0,0006 m³ × Bs. 8 = Bs. 0,0048 → 0.
    expect(Reading::amountFor(1_001, 820))->toBe(821)
        ->and(Reading::amountFor(1, 600))->toBe(1)
        ->and(Reading::amountFor(0, 820))->toBe(0);
});

it('cobra por lecturas, por monto, y guarda las lecturas aunque no haya consumo', function () {
    ($this->upload)([
        ['unit' => 'A-101', 'previous' => 100, 'current' => 112.5],
        ['unit' => 'a-102', 'amount' => '85,50'],
        // Sin consumo: no hay cargo, pero la lectura queda para el mes siguiente.
        ['unit' => 'A-103', 'previous' => 40, 'current' => 40],
    ], ['unit_price' => '8.20'])
        ->assertRedirect("/condominio/cobranza/cargos/consumos?cuenta={$this->water->id}&mes=2026-12");

    expect(consumptionResult('charges'))->toBe(2)
        // 12,5 m³ × Bs. 8,20 = Bs. 102,50; más Bs. 85,50.
        ->and(consumptionResult('total'))->toBe(18_800)
        ->and(consumptionResult('without_consumption'))->toBe(1)
        ->and(consumptionResult('rows_failed'))->toBe(0);

    $charges = ($this->inCondo)(fn () => Charge::query()->get()->keyBy('unit_id'));
    expect($charges[$this->a101->id]->amount)->toBe(10_250)
        ->and($charges[$this->a102->id]->amount)->toBe(8_550)
        ->and($charges->has($this->a103->id))->toBeFalse()
        ->and($charges[$this->a101->id]->concept)->toBe('Consumo de agua 12/2026')
        ->and($charges[$this->a101->id]->due_date->toDateString())->toBe('2026-12-15')
        ->and($charges[$this->a101->id]->charge_batch_id)->not->toBeNull();

    $entries = ($this->inCondo)(fn () => LedgerEntry::query()->get());
    expect($entries)->toHaveCount(2)
        ->and($entries->every(fn (LedgerEntry $entry) => $entry->direction === LedgerDirection::Debit))->toBeTrue();

    $readings = ($this->inCondo)(fn () => MeterReading::query()->get()->keyBy('unit_id'));
    expect($readings)->toHaveCount(2)
        ->and($readings[$this->a101->id]->current)->toBe('112.500')
        ->and($readings[$this->a101->id]->charge_id)->toBe($charges[$this->a101->id]->id)
        ->and($readings[$this->a103->id]->charge_id)->toBeNull();
});

it('reporta los errores por fila e importa el resto', function () {
    ($this->upload)([
        ['unit' => 'A-101', 'previous' => 100, 'current' => 90],
        ['unit' => 'Z-9', 'amount' => '10'],
        ['unit' => 'PISCINA', 'amount' => '10'],
        ['unit' => 'A-102', 'amount' => 'diez'],
        ['unit' => 'A-103', 'current' => 50],
        ['unit' => 'A-103', 'amount' => '30'],
        ['unit' => 'A-103', 'amount' => '31'],
        ['previous' => 1, 'current' => 2],
    ]);

    expect(consumptionResult('charges'))->toBe(1)
        ->and(consumptionResult('rows_failed'))->toBe(7)
        ->and(consumptionResult('report'))->toBeString();

    $messages = collect(consumptionResult('errors'))->mapWithKeys(fn (array $error) => [$error['row'] => implode(' ', $error['messages'])]);
    expect($messages[2])->toContain('menor que la anterior')
        ->and($messages[3])->toContain('Z-9 no existe')
        ->and($messages[4])->toContain('PISCINA no existe o no recibe cargos')
        ->and($messages[5])->toContain('monto es un número')
        ->and($messages[6])->toContain('Faltan la lectura anterior o la actual')
        ->and($messages[8])->toContain('ya está en la fila 7')
        ->and($messages[9])->toContain('Falta la unidad');

    // El reporte de errores se baja como Excel con las mismas columnas, para corregir y volver a subir.
    $download = ($this->as)()->get('/condominio/cobranza/cargos/consumos/errores/'.consumptionResult('report'))->assertOk();
    $sheet = Excel::toArray(new class implements Import {}, $download->getFile()->getPathname(), null, ExcelType::XLSX)[0];
    expect($sheet[0])->toBe(['Fila', 'Unidad', 'Lectura anterior', 'Lectura actual', 'Monto', 'Errores'])
        ->and($sheet)->toHaveCount(8);
});

it('con lecturas pide el precio por unidad', function () {
    ($this->upload)([['unit' => 'A-101', 'previous' => 1, 'current' => 5]]);

    expect(consumptionResult('charges'))->toBe(0)
        ->and(collect(consumptionResult('errors'))->first()['messages'][0])->toContain('precio por unidad');

    ($this->upload)([['unit' => 'A-101', 'previous' => 1, 'current' => 5]], ['unit_price' => 'ocho'])->assertSessionHasErrors('unit_price');
});

it('reimportar no duplica: la unidad que ya tiene el cargo del mes da error', function () {
    ($this->upload)([['unit' => 'A-101', 'amount' => '50']]);
    ($this->upload)([['unit' => 'A-101', 'amount' => '50'], ['unit' => 'A-102', 'amount' => '60']]);

    expect(consumptionResult('charges'))->toBe(1)
        ->and(collect(consumptionResult('errors'))->first()['messages'][0])->toContain('ya tiene el cargo de 12/2026')
        ->and(($this->inCondo)(fn () => Charge::query()->count()))->toBe(2)
        ->and(($this->inCondo)(fn () => ChargeBatch::query()->count()))->toBe(2);
});

it('la plantilla trae las unidades y la lectura actual del mes anterior', function () {
    ($this->upload)([['unit' => 'A-101', 'previous' => 100, 'current' => 112.5]], ['period' => '2026-11', 'unit_price' => '8']);

    $download = ($this->as)()->get("/condominio/cobranza/cargos/consumos/plantilla?cuenta={$this->water->id}&mes=2026-12")->assertOk();
    $sheet = Excel::toArray(new class implements Import {}, $download->getFile()->getPathname(), null, ExcelType::XLSX)[0];

    expect($sheet[0])->toBe(['Unidad', 'Lectura anterior', 'Lectura actual', 'Monto'])
        ->and(array_column(array_slice($sheet, 1), 0))->toBe(['A-101', 'A-102', 'A-103'])
        ->and((float) $sheet[1][1])->toBe(112.5)
        ->and($sheet[2][1])->toBeNull();
});

it('no carga en cuentas inactivas ni más allá del mes que viene', function () {
    ($this->upload)([['unit' => 'A-101', 'amount' => '50']], ['period' => '2027-02'])
        ->assertSessionHasErrors(['period' => 'Se pueden generar cargos hasta el mes que viene.']);

    ($this->inCondo)(fn () => $this->water->update(['is_active' => false]));
    ($this->upload)([['unit' => 'A-101', 'amount' => '50']])
        ->assertSessionHasErrors(['account_id' => 'Solo se cargan consumos de cuentas de ingreso activas.']);

    expect(($this->inCondo)(fn () => Charge::query()->count()))->toBe(0);
});

it('la base no acepta lecturas que bajan', function () {
    $row = ['condominium_id' => $this->condominium->id, 'account_id' => $this->water->id, 'unit_id' => $this->a101->id,
        'period' => '2026-12-01', 'previous' => 10, 'current' => 9];

    expect(fn () => DB::transaction(fn () => DB::table('meter_readings')->insert($row)))->toThrow(QueryException::class, 'meter_readings_values_check');
});

it('directorio no carga consumos; no se carga en cuentas de otro condominio', function () {
    $board = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $board, CondominiumRole::Board);

    ($this->as)($board)->get('/condominio/cobranza/cargos/consumos')->assertForbidden();
    ($this->as)($board)->post('/condominio/cobranza/cargos/consumos', ['file' => consumptionFile([['unit' => 'A-101', 'amount' => '1']])])->assertForbidden();

    $other = Condominium::factory()->create();
    app(EnsureSystemAccounts::class)->handle($other->id);
    $otherExpen = $this->tenant->run($other->id, fn () => Account::query()->sole());

    ($this->upload)([['unit' => 'A-101', 'amount' => '1']], ['account_id' => $otherExpen->id])->assertSessionHasErrors('account_id');
    ($this->as)()->get("/condominio/cobranza/cargos/consumos/plantilla?cuenta={$otherExpen->id}")->assertNotFound();
});

it('SP4: sin la función de servicios del plan no se cargan consumos ni se ofrece el botón', function () {
    $this->condominium->organization->update(['plan_id' => Plan::query()->where('name', 'Básico')->value('id')]);

    ($this->as)()->get('/condominio/cobranza/cargos/consumos')->assertForbidden();
    ($this->upload)([['unit' => 'A-101', 'amount' => '50']])->assertForbidden();
    ($this->as)()->get('/condominio/cobranza/cargos')->assertOk()->assertInertia(fn (Assert $page) => $page->where('tenant.features', []));
});
