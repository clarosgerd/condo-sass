<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Exports\Enums\ExportStatus;
use App\Modules\Exports\Jobs\GenerateExport;
use App\Modules\Exports\Models\Export;
use App\Modules\Exports\Notifications\ExportReady;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Export\ExportRegistry;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
 * J1 (BIL-15, PLT-02): cada tabla de cobranza se exporta a Excel y PDF con los filtros aplicados.
 * Hasta exports.sync_max_rows filas se baja en el momento; más, va a la cola y se avisa por correo.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-18 10:00', 'America/La_Paz'));
    Storage::fake('local');
    Notification::fake();
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['name' => 'Torres del Sol', 'timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->a101, $this->a102] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101']),
        Unit::factory()->create(['code' => 'A-102']),
    ]);
    $this->expen = ($this->inCondo)(fn () => Account::query()->where('code', 'EXPEN')->sole());

    ($this->inCondo)(function () {
        foreach ([[$this->a101, 50_000], [$this->a102, 30_000]] as [$unit, $amount]) {
            app(CreateCharge::class)->handle($this->expen, [
                'unit_id' => $unit->id, 'concept' => 'Expensas 11/2026', 'amount' => $amount,
                'period' => CarbonImmutable::parse('2026-11-01'), 'due_date' => CarbonImmutable::parse('2026-11-10'),
            ]);
        }

        foreach ([[$this->a101, PaymentMethod::Transfer, 20_000, 'TRX-1'], [$this->a101, PaymentMethod::Cash, 5_000, null], [$this->a102, PaymentMethod::Transfer, 12_345, 'TRX-2']] as [$unit, $method, $amount, $reference]) {
            app(RegisterPayment::class)->handle([
                'unit_id' => $unit->id, 'method' => $method, 'amount' => $amount, 'reference' => $reference,
                'paid_on' => CarbonImmutable::parse('2026-12-15'),
            ]);
        }
    });

    $this->member = function (CondominiumRole $role, string $name = 'Carmen Contadora') {
        $user = User::factory()->create(['name' => $name]);
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $user;
    };
    $this->accountant = ($this->member)(CondominiumRole::Accountant);
    $this->as = fn (User $user) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);

    /** Las filas de la tabla del Excel bajado (debajo del encabezado de la fila 5). */
    $this->sheet = function (TestResponse $response): array {
        $path = $response->baseResponse->getFile()->getPathname();
        $rows = IOFactory::load($path)->getActiveSheet()->toArray(null, false, false);

        return ['title' => $rows[0][0], 'filters' => $rows[1][0], 'header' => $rows[4], 'rows' => array_slice($rows, 5)];
    };
});

it('exporta cada tabla de cobranza a Excel y PDF', function (string $type, string $title) {
    foreach (['xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'pdf' => 'application/pdf'] as $format => $mime) {
        $response = ($this->as)($this->accountant)->get("/condominio/exportaciones/nueva/{$type}?format={$format}")->assertOk();

        expect($response->headers->get('content-type'))->toBe($mime)
            ->and($response->headers->get('content-disposition'))->toContain(str($title)->slug().'-2026-12-18.'.$format)
            ->and(file_get_contents($response->baseResponse->getFile()->getPathname()))->toStartWith($format === 'pdf' ? '%PDF' : 'PK');
    }

    expect(($this->sheet)(($this->as)($this->accountant)->get("/condominio/exportaciones/nueva/{$type}?format=xlsx"))['title'])
        ->toBe('Torres del Sol · '.$title);
})->with([
    ['billing.accounts', 'Cuentas'],
    ['billing.charge-batches', 'Generaciones de cargos'],
    ['billing.charges', 'Cargos'],
    ['billing.charge-summary', 'Resumen de cargos'],
    ['billing.debts', 'Estado de deudas'],
    ['billing.payment-requests', 'Solicitudes de pago'],
    ['billing.refunds', 'Reintegros'],
    ['billing.qr-payments', 'Pagos por QR'],
    ['billing.qr-daily', 'Conciliación de pagos por QR'],
    ['billing.payments', 'Abonos'],
]);

it('exporta con los filtros, la búsqueda y el orden de la pantalla', function () {
    $sheet = ($this->sheet)(($this->as)($this->accountant)->get('/condominio/exportaciones/nueva/billing.payments?format=xlsx&method=transfer&sort=amount&direction=asc&page=2&per_page=10'));

    expect($sheet['filters'])->toBe('Filtros: Forma de pago: Transferencia')
        ->and($sheet['header'])->toBe(['Recibo', 'Fecha', 'Unidad', 'Forma de pago', 'Referencia', 'Monto', 'Aplicado', 'Reintegrado', 'A favor'])
        // Sin paginar: las dos transferencias, de menor a mayor, y la fila de totales.
        ->and(array_map(fn (array $row) => [$row[0], $row[2], $row[4], $row[5]], $sheet['rows']))->toBe([
            ['000003', 'A-102', 'TRX-2', 123.45],
            ['000001', 'A-101', 'TRX-1', 200],
            ['Total', null, null, '=SUM(F6:F7)'],
        ]);

    $search = ($this->sheet)(($this->as)($this->accountant)->get('/condominio/exportaciones/nueva/billing.payments?format=xlsx&q=TRX-2&unit='.$this->a102->id));
    expect($search['filters'])->toBe('Filtros: Unidad: A-102 · Búsqueda: «TRX-2»')
        ->and(count($search['rows']))->toBe(2);

    $none = ($this->sheet)(($this->as)($this->accountant)->get('/condominio/exportaciones/nueva/billing.charges?format=xlsx'));
    expect($none['filters'])->toBe('Sin filtros: todas las filas.');
});

it('el estado de deudas sale con los mismos números que la pantalla', function () {
    $sheet = ($this->sheet)(($this->as)($this->accountant)->get('/condominio/exportaciones/nueva/billing.debts?format=xlsx&sort=code&direction=asc'));

    expect($sheet['filters'])->toBe('Filtros: Al 18/12/2026')
        ->and(array_map(fn (array $row) => [$row[0], $row[2], $row[5]], array_slice($sheet['rows'], 0, 2)))->toBe([
            ['A-101', 1, 250],
            ['A-102', 1, 176.55],
        ]);
});

it('solo exporta quien puede ver el listado', function () {
    $guard = ($this->member)(CondominiumRole::Guard);
    $board = ($this->member)(CondominiumRole::Board);

    ($this->as)($guard)->get('/condominio/exportaciones/nueva/billing.payments?format=xlsx')->assertForbidden();
    ($this->as)($guard)->get('/condominio/exportaciones')->assertForbidden();
    ($this->as)($this->accountant)->get('/condominio/exportaciones/nueva/no.existe?format=xlsx')->assertForbidden();
    ($this->as)($board)->get('/condominio/exportaciones/nueva/billing.payments?format=xlsx')->assertOk();
    auth()->logout();
    $this->get('/condominio/exportaciones/nueva/billing.payments')->assertRedirect('/login');
});

it('si es grande, la arma en la cola, avisa por correo y la baja solo quien la pidió', function () {
    config(['exports.sync_max_rows' => 2]);

    ($this->as)($this->accountant)->from('/condominio/cobranza/abonos')
        ->get('/condominio/exportaciones/nueva/billing.payments?format=xlsx&sort=amount')
        ->assertRedirect('/condominio/cobranza/abonos')
        ->assertInertiaFlash('toast.message', 'Son 3 filas: la preparamos aparte y te avisamos por correo. También la vas a encontrar en Exportaciones.');

    $export = ($this->inCondo)(fn () => Export::query()->sole());
    expect($export->status)->toBe(ExportStatus::Done)
        ->and($export->rows)->toBe(3)
        ->and($export->params)->toBe(['sort' => 'amount'])
        ->and($export->user_id)->toBe($this->accountant->id)
        ->and($export->file_name)->toBe('abonos-2026-12-18.xlsx');
    Storage::disk('local')->assertExists((string) $export->file_path);
    Notification::assertSentTo($this->accountant, ExportReady::class, fn (ExportReady $notification) => $notification->toMail($this->accountant)->subject === 'Torres del Sol: tu exportación de Abonos está lista');

    ($this->as)($this->accountant)->get('/condominio/exportaciones')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/exports/index')
            ->where('exports.0.title', 'Abonos')
            ->where('exports.0.status', 'done')
            ->where('exports.0.rows', 3));

    $download = ($this->as)($this->accountant)->get('/condominio/exportaciones/'.$export->id.'/descargar')->assertOk();
    expect($download->headers->get('content-disposition'))->toContain('abonos-2026-12-18.xlsx');

    // Otra persona, aunque pueda exportar, no la ve ni la baja.
    $other = ($this->member)(CondominiumRole::Admin, 'Ana Admin');
    ($this->as)($other)->get('/condominio/exportaciones/'.$export->id.'/descargar')->assertForbidden();
    ($this->as)($other)->get('/condominio/exportaciones')->assertInertia(fn (Assert $page) => $page->where('exports', []));
});

it('un PDF con demasiadas filas pide filtrar o usar Excel', function () {
    config(['exports.pdf_max_rows' => 2]);

    ($this->as)($this->accountant)->from('/condominio/cobranza/abonos')
        ->get('/condominio/exportaciones/nueva/billing.payments?format=pdf')
        ->assertRedirect('/condominio/cobranza/abonos')
        ->assertInertiaFlash('toast.type', 'error');

    expect(($this->inCondo)(fn () => Export::query()->count()))->toBe(0);
});

it('si la exportación de la cola falla, queda marcada y no deja archivo', function () {
    app(ExportRegistry::class)->register('test.falla', fn () => true, fn () => throw new RuntimeException('Se cortó la base'));
    $export = ($this->inCondo)(fn () => Export::query()->create([
        'user_id' => $this->accountant->id, 'type' => 'test.falla', 'title' => 'Prueba', 'format' => 'xlsx', 'params' => [], 'status' => 'pending',
    ]));

    expect(fn () => dispatch_sync((new GenerateExport($export->id))->forTenant($this->condominium->id)))->toThrow(RuntimeException::class);

    $export = ($this->inCondo)(fn () => $export->fresh());
    expect($export?->status)->toBe(ExportStatus::Failed)
        ->and($export?->error)->toBe('Se cortó la base')
        ->and(Storage::disk('local')->allFiles())->toBe([]);
    Notification::assertNothingSent();
});

it('borra las exportaciones de más de 7 días con sus archivos', function () {
    $make = fn (string $createdAt) => ($this->inCondo)(function () use ($createdAt) {
        $path = 'exports/'.$this->condominium->id.'/'.str()->uuid().'.xlsx';
        Storage::disk('local')->put($path, 'x');

        return Export::query()->forceCreate([
            'user_id' => $this->accountant->id, 'type' => 'billing.payments', 'title' => 'Abonos', 'format' => 'xlsx', 'params' => [],
            'status' => 'done', 'rows' => 1, 'file_path' => $path, 'file_name' => 'abonos.xlsx', 'created_at' => $createdAt,
        ]);
    });
    $old = $make('2026-12-10 09:00');
    $recent = $make('2026-12-16 09:00');

    $this->artisan('exportaciones:limpiar')->assertSuccessful();

    expect(($this->inCondo)(fn () => Export::query()->pluck('id')->all()))->toBe([$recent->id]);
    Storage::disk('local')->assertMissing((string) $old->file_path);
    Storage::disk('local')->assertExists((string) $recent->file_path);
});
