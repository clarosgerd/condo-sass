<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterExpense;
use App\Modules\Billing\Actions\VoidExpense;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Supplier;
use App\Modules\Billing\Support\ReceiptFiles;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
 * EG1 (EGR-01..03, ACC-21): egresos del condominio y directorio de proveedores.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    Storage::fake(ReceiptFiles::DISK);
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->services, $this->maintenance, $this->income, $this->closed, $this->light, $this->cleaning, $this->gone] = ($this->inCondo)(fn () => [
        Account::factory()->create(['code' => 'SERV', 'name' => 'Servicios básicos', 'type' => AccountType::Expense]),
        Account::factory()->create(['code' => 'MANT', 'name' => 'Mantenimiento', 'type' => AccountType::Expense]),
        Account::query()->where('code', 'EXPEN')->sole(),
        Account::factory()->create(['code' => 'VIEJA', 'name' => 'Cuenta cerrada', 'type' => AccountType::Expense, 'is_active' => false]),
        Supplier::query()->create(['name' => 'Electricidad del Valle', 'nit' => '1000000017']),
        Supplier::query()->create(['name' => 'Limpiezas Illimani']),
        Supplier::query()->create(['name' => 'Ya no trabaja', 'is_active' => false]),
    ]);

    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);
        $this->actor = $user;

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
    $this->expense = fn (array $data = []) => ($this->inCondo)(fn () => app(RegisterExpense::class)->handle([
        'account_id' => $this->services->id, 'spent_on' => CarbonImmutable::parse('2026-12-08'), 'description' => 'Luz de diciembre',
        'amount' => 38_500, 'method' => ExpenseMethod::Transfer, ...$data,
    ]));
    $this->valid = fn (array $data = []) => [
        'account_id' => $this->services->id, 'supplier_id' => $this->light->id, 'spent_on' => '2026-12-08',
        'description' => 'Luz de áreas comunes', 'amount' => '385.50', 'method' => 'transfer', ...$data,
    ];
    $this->sheet = function (TestResponse $response): array {
        $rows = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false);

        return ['filters' => $rows[1][0], 'header' => $rows[4], 'rows' => array_values(array_filter(array_slice($rows, 5), fn (array $row) => array_filter($row) !== []))];
    };
});

describe('registro', function () {
    it('registra un egreso con proveedor, factura y comprobante', function () {
        $response = ($this->as)(CondominiumRole::Admin)->post('/condominio/cobranza/egresos', ($this->valid)([
            'reference' => 'TRX-991', 'invoice_number' => '1234', 'invoice_nit' => '1000000017', 'invoice_authorization' => 'ABC-CUF-1',
            'receipt' => UploadedFile::fake()->create('factura.pdf', 120, 'application/pdf'),
        ]));

        $expense = ($this->inCondo)(fn () => Expense::query()->sole());
        $response->assertRedirect('/condominio/cobranza/egresos/'.$expense->id);

        expect($expense->label())->toBe('E-0001')
            ->and($expense->amount)->toBe(38_550)
            ->and($expense->method)->toBe(ExpenseMethod::Transfer)
            ->and($expense->supplier_id)->toBe($this->light->id)
            ->and($expense->invoice_authorization)->toBe('ABC-CUF-1')
            ->and($expense->recorded_by)->toBe($this->actor->id)
            ->and($expense->receipt_name)->toBe('factura.pdf');
        Storage::disk(ReceiptFiles::DISK)->assertExists((string) $expense->receipt_path);

        ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/egresos/'.$expense->id)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('condominium/billing/expenses/show')
                ->where('expense.number', 'E-0001')
                ->where('expense.supplier', 'Electricidad del Valle')
                ->where('expense.supplier_nit', '1000000017')
                ->where('expense.has_receipt', true)
                ->where('can.void', true));
        ($this->as)(CondominiumRole::Board)->get('/condominio/cobranza/egresos/'.$expense->id.'/comprobante')->assertOk()->assertDownload('factura.pdf');
    });

    it('numera los egresos del condominio sin saltos', function () {
        foreach (range(1, 3) as $i) {
            ($this->expense)();
        }

        expect(($this->inCondo)(fn () => Expense::query()->orderBy('number')->get()->map->label()->all()))->toBe(['E-0001', 'E-0002', 'E-0003']);
    });

    it('rechaza datos inválidos', function (Closure $data, string $field) {
        ($this->as)(CondominiumRole::Admin)->post('/condominio/cobranza/egresos', ($this->valid)($data($this)))->assertSessionHasErrors($field);

        expect(($this->inCondo)(fn () => Expense::query()->count()))->toBe(0);
    })->with([
        'cuenta de ingreso' => [fn ($test) => ['account_id' => $test->income->id], 'account_id'],
        'cuenta inactiva' => [fn ($test) => ['account_id' => $test->closed->id], 'account_id'],
        'proveedor inactivo' => [fn ($test) => ['supplier_id' => $test->gone->id], 'supplier_id'],
        'fecha futura' => [fn () => ['spent_on' => '2026-12-17'], 'spent_on'],
        'monto cero' => [fn () => ['amount' => '0'], 'amount'],
        'sin detalle' => [fn () => ['description' => '  '], 'description'],
        'NIT con letras' => [fn () => ['invoice_nit' => '12A'], 'invoice_nit'],
        // RE7: lo que pide el Registro de Compras del SIAT.
        'factura con letras' => [fn () => ['invoice_number' => 'F-77', 'invoice_authorization' => 'CUF-1'], 'invoice_number'],
        'factura sin autorización' => [fn () => ['invoice_number' => '77'], 'invoice_authorization'],
        'autorización en cero' => [fn () => ['invoice_number' => '77', 'invoice_authorization' => '0'], 'invoice_authorization'],
        'forma de pago' => [fn () => ['method' => 'deposit'], 'method'],
    ]);

    it('el formulario ofrece solo cuentas de egreso y proveedores activos', function () {
        ($this->as)(CondominiumRole::Admin)->get('/condominio/cobranza/egresos/nuevo')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('condominium/billing/expenses/create')
                ->where('accounts', fn ($accounts) => collect($accounts)->pluck('label')->all() === ['MANT · Mantenimiento', 'SERV · Servicios básicos'])
                ->where('suppliers', fn ($suppliers) => collect($suppliers)->pluck('label')->all() === ['Electricidad del Valle', 'Limpiezas Illimani'])
                ->where('methods', fn ($methods) => collect($methods)->pluck('value')->all() === ['cash', 'transfer', 'check', 'qr'])
                ->where('today', '2026-12-16'));
    });
});

describe('anulación', function () {
    it('anula con motivo: no se borra y deja de contar', function () {
        $expense = ($this->expense)();
        ($this->expense)(['amount' => 10_000, 'description' => 'Foco']);

        ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/egresos/'.$expense->id.'/anular', ['reason' => 'Cargado dos veces'])
            ->assertRedirect('/condominio/cobranza/egresos/'.$expense->id);

        $expense = ($this->inCondo)(fn () => $expense->fresh());
        expect($expense?->isVoid())->toBeTrue()
            ->and($expense?->void_reason)->toBe('Cargado dos veces')
            ->and($expense?->voided_by)->toBe($this->actor->id);

        ($this->as)(CondominiumRole::Admin)->get('/condominio/cobranza/egresos')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('expenses.data', fn ($rows) => collect($rows)->pluck('description')->all() === ['Foco'])
                ->where('totals', ['count' => 1, 'amount' => 10_000]));
        ($this->as)(CondominiumRole::Admin)->get('/condominio/cobranza/egresos?status=void')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('expenses.data.0.void', true)->where('expenses.data.0.number', 'E-0001'));
    });

    it('pide motivo y no anula dos veces', function () {
        $expense = ($this->expense)();
        $as = ($this->as)(CondominiumRole::Admin);

        $as->post('/condominio/cobranza/egresos/'.$expense->id.'/anular', ['reason' => ''])->assertSessionHasErrors('reason');
        ($this->inCondo)(fn () => app(VoidExpense::class)->handle($expense, 'Error'));
        $as->post('/condominio/cobranza/egresos/'.$expense->id.'/anular', ['reason' => 'Otra vez'])->assertForbidden();

        expect(($this->inCondo)(fn () => $expense->fresh()?->void_reason))->toBe('Error');
    });
});

describe('listado', function () {
    beforeEach(function () {
        ($this->expense)(['supplier_id' => $this->light->id]);
        ($this->expense)(['account_id' => $this->maintenance->id, 'description' => 'Bomba de agua', 'amount' => 52_000, 'method' => ExpenseMethod::Cash, 'spent_on' => CarbonImmutable::parse('2026-11-20')]);
        ($this->expense)(['supplier_id' => $this->cleaning->id, 'description' => 'Limpieza', 'amount' => 150_000, 'invoice_number' => 'F-77']);
    });

    it('filtra por cuenta, proveedor, forma de pago, fechas y búsqueda', function (Closure $query, array $expected) {
        ($this->as)(CondominiumRole::Admin)->get('/condominio/cobranza/egresos?'.http_build_query($query($this)))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('expenses.data', fn ($rows) => collect($rows)->pluck('description')->all() === $expected));
    })->with([
        'todo, lo último primero' => [fn () => [], ['Limpieza', 'Bomba de agua', 'Luz de diciembre']],
        'cuenta' => [fn ($test) => ['account' => $test->maintenance->id], ['Bomba de agua']],
        'proveedor' => [fn ($test) => ['supplier' => $test->light->id], ['Luz de diciembre']],
        'efectivo' => [fn () => ['method' => 'cash'], ['Bomba de agua']],
        'diciembre' => [fn () => ['from' => '2026-12-01', 'to' => '2026-12-31'], ['Limpieza', 'Luz de diciembre']],
        'factura' => [fn () => ['q' => 'F-77'], ['Limpieza']],
        'por monto' => [fn () => ['sort' => 'amount', 'direction' => 'desc'], ['Limpieza', 'Bomba de agua', 'Luz de diciembre']],
    ]);

    it('exporta a Excel; los anulados van sin monto', function () {
        ($this->inCondo)(fn () => app(VoidExpense::class)->handle(Expense::query()->where('description', 'Bomba de agua')->sole(), 'Duplicado'));

        $sheet = ($this->sheet)(($this->as)(CondominiumRole::Accountant)->get('/condominio/exportaciones/nueva/billing.expenses?format=xlsx&status=all'));

        expect($sheet['filters'])->toContain('Registrados y anulados')
            ->and($sheet['header'])->toBe(['Número', 'Fecha', 'Cuenta', 'Proveedor', 'Detalle', 'Forma de pago', 'Referencia', 'N.º de factura', 'NIT', 'Autorización o CUF', 'Monto', 'Estado'])
            ->and(array_column($sheet['rows'], 4))->toBe(['Limpieza', 'Bomba de agua', 'Luz de diciembre', null])
            ->and($sheet['rows'][1][10])->toBeNull()
            ->and($sheet['rows'][1][11])->toBe('Anulado: Duplicado')
            // El total es una suma de la columna: la celda vacía del anulado no cuenta.
            ->and($sheet['rows'][3][10])->toStartWith('=SUM(');
    });

    it('el panel muestra los gastos del mes', function () {
        ($this->as)(CondominiumRole::Admin)->get('/dashboard')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('indicators.0.items', fn ($items) => collect($items)->firstWhere('key', 'expenses_month') === [
                'key' => 'expenses_month', 'group' => 'money', 'label' => 'Gastos del mes', 'value' => 188_500, 'format' => 'money',
                'hint' => '2 egresos', 'href' => route('condominium.billing.expenses.index', ['from' => '2026-12-01', 'to' => '2026-12-31']), 'tone' => 'neutral',
            ]));
    });
});

describe('proveedores', function () {
    it('crea y edita; el nombre no se repite', function () {
        $as = ($this->as)(CondominiumRole::Admin);

        $as->post('/condominio/cobranza/proveedores', ['name' => 'Ferretería Central', 'nit' => '123', 'phone' => '777', 'is_active' => '1'])
            ->assertRedirect('/condominio/cobranza/proveedores');
        $as->post('/condominio/cobranza/proveedores', ['name' => 'ferretería central', 'is_active' => '1'])->assertSessionHasErrors('name');

        $supplier = ($this->inCondo)(fn () => Supplier::query()->where('name', 'Ferretería Central')->sole());
        // Sin la casilla, queda inactivo.
        $as->put('/condominio/cobranza/proveedores/'.$supplier->id, ['name' => 'Ferretería Central', 'nit' => '123'])->assertRedirect();

        expect(($this->inCondo)(fn () => $supplier->fresh()?->is_active))->toBeFalse()
            ->and(($this->inCondo)(fn () => $supplier->fresh()?->nit))->toBe('123');
    });

    it('lista con los egresos de cada uno y filtra', function () {
        ($this->expense)(['supplier_id' => $this->light->id]);
        ($this->expense)(['supplier_id' => $this->light->id]);

        ($this->as)(CondominiumRole::Board)->get('/condominio/cobranza/proveedores')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('condominium/billing/suppliers/index')
                ->where('suppliers.data', fn ($rows) => collect($rows)->map(fn ($row) => [$row['name'], $row['expenses_count']])->all() === [
                    ['Electricidad del Valle', 2], ['Limpiezas Illimani', 0], ['Ya no trabaja', 0],
                ])
                ->where('can.create', false));
        ($this->as)(CondominiumRole::Admin)->get('/condominio/cobranza/proveedores?status=inactive')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('suppliers.data', fn ($rows) => collect($rows)->pluck('name')->all() === ['Ya no trabaja']));
    });

    it('se borra solo si no tiene egresos', function () {
        ($this->expense)(['supplier_id' => $this->light->id]);
        $as = ($this->as)(CondominiumRole::Admin);

        $as->delete('/condominio/cobranza/proveedores/'.$this->light->id)->assertForbidden();
        $as->delete('/condominio/cobranza/proveedores/'.$this->cleaning->id)->assertRedirect('/condominio/cobranza/proveedores');

        expect(($this->inCondo)(fn () => Supplier::query()->pluck('name')->sort()->values()->all()))->toBe(['Electricidad del Valle', 'Ya no trabaja']);
    });
});

it('cada rol ve o registra según su permiso', function (CondominiumRole $role, int $view, int $create) {
    $expense = ($this->expense)();
    $as = ($this->as)($role);

    $as->get('/condominio/cobranza/egresos')->assertStatus($view);
    $as->get('/condominio/cobranza/egresos/'.$expense->id)->assertStatus($view);
    $as->get('/condominio/cobranza/proveedores')->assertStatus($view);
    $as->get('/condominio/exportaciones/nueva/billing.expenses?format=xlsx')->assertStatus($view);
    $as->get('/condominio/cobranza/egresos/nuevo')->assertStatus($create);
    $as->get('/condominio/cobranza/proveedores/nuevo')->assertStatus($create);
    $as->post('/condominio/cobranza/egresos/'.$expense->id.'/anular', ['reason' => 'x'])->assertStatus($create === 200 ? 302 : 403);
})->with([
    'administración' => [CondominiumRole::Admin, 200, 200],
    'contador' => [CondominiumRole::Accountant, 200, 200],
    'directorio' => [CondominiumRole::Board, 200, 403],
    'guardia' => [CondominiumRole::Guard, 403, 403],
    'propietario' => [CondominiumRole::Owner, 403, 403],
]);

it('no ve egresos ni proveedores de otro condominio', function () {
    $other = Condominium::factory()->create();
    app(EnsureSystemAccounts::class)->handle($other->id);
    [$foreign, $supplier] = $this->tenant->run($other->id, function () {
        $account = Account::factory()->create(['code' => 'SERV', 'type' => AccountType::Expense]);

        return [
            app(RegisterExpense::class)->handle(['account_id' => $account->id, 'spent_on' => CarbonImmutable::parse('2026-12-01'), 'description' => 'Ajeno', 'amount' => 1_000, 'method' => ExpenseMethod::Cash]),
            Supplier::query()->create(['name' => 'Ajeno']),
        ];
    });
    $as = ($this->as)(CondominiumRole::Admin);

    $as->get('/condominio/cobranza/egresos/'.$foreign->id)->assertNotFound();
    $as->get('/condominio/cobranza/proveedores/'.$supplier->id.'/editar')->assertNotFound();
    $as->post('/condominio/cobranza/egresos', ($this->valid)(['supplier_id' => $supplier->id]))->assertSessionHasErrors('supplier_id');
});
