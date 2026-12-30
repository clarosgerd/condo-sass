<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterExpense;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Actions\RegisterRefund;
use App\Modules\Billing\Actions\VoidExpense;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Supplier;
use App\Modules\Billing\Support\SiatPurchaseFile;
use App\Modules\Billing\Support\SystemAccounts;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Export\ExportColumn;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
 * RE3: ingresos y egresos (REP-08), gastos por proveedor y cuenta (REP-08), libro por cuenta y libro
 * de compras (REP-09). Criterio: ingresos + custodia = abonos − reintegros, como el panel.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->a101, $this->a102, $this->a103, $this->a104] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101']),
        Unit::factory()->create(['code' => 'A-102']),
        Unit::factory()->create(['code' => 'A-103']),
        Unit::factory()->create(['code' => 'A-104']),
    ]);
    [$this->expen, $this->water, $this->deposits, $this->services, $this->maintenance, $this->light] = ($this->inCondo)(fn () => [
        Account::query()->where('code', 'EXPEN')->sole(),
        Account::factory()->create(['code' => 'AGUA', 'name' => 'Consumo de agua']),
        app(EnsureSystemAccounts::class)->onDemand(SystemAccounts::DEPOSITS),
        Account::factory()->create(['code' => 'SERV', 'name' => 'Servicios básicos', 'type' => AccountType::Expense]),
        Account::factory()->create(['code' => 'MANT', 'name' => 'Mantenimiento', 'type' => AccountType::Expense]),
        Supplier::query()->create(['name' => 'Electricidad del Valle', 'nit' => '1000000017']),
    ]);

    $charge = fn (Unit $unit, string $month, int $amount, ?Account $account = null) => ($this->inCondo)(
        fn () => app(CreateCharge::class)->handle($account ?? $this->expen, [
            'unit_id' => $unit->id, 'concept' => 'Cargo '.$month, 'amount' => $amount,
            'period' => CarbonImmutable::parse($month.'-01'), 'due_date' => CarbonImmutable::parse($month.'-10'),
        ]),
    );
    $pay = fn (Unit $unit, int $amount, string $paidOn) => ($this->inCondo)(fn () => app(RegisterPayment::class)->handle([
        'unit_id' => $unit->id, 'method' => PaymentMethod::Cash, 'amount' => $amount, 'paid_on' => CarbonImmutable::parse($paidOn),
    ]));
    $spend = fn (Account $account, string $on, int $amount, array $data = []) => ($this->inCondo)(fn () => app(RegisterExpense::class)->handle([
        'account_id' => $account->id, 'spent_on' => CarbonImmutable::parse($on), 'description' => 'Gasto '.$on,
        'amount' => $amount, 'method' => ExpenseMethod::Transfer, ...$data,
    ]));

    // El año anterior: diciembre de 2025 pagado entero y un gasto.
    $charge($this->a101, '2025-12', 30_000);
    $pay($this->a101, 30_000, '2025-12-05');
    $spend($this->services, '2025-12-08', 30_000);

    // Noviembre: A-101 paga su expensa; A-102 paga el agua y deja 30 a cuenta.
    $charge($this->a101, '2026-11', 30_000);
    $charge($this->a102, '2026-11', 5_000, $this->water);
    $pay($this->a101, 30_000, '2026-11-05');
    $pay($this->a102, 8_000, '2026-11-20');
    $spend($this->services, '2026-11-08', 38_500, ['supplier_id' => $this->light->id, 'invoice_number' => 'F-11']);

    // Diciembre: la expensa de A-102 toma los 30 a cuenta (quedan en noviembre) y paga el resto.
    $charge($this->a102, '2026-12', 30_000);
    $pay($this->a102, 27_000, '2026-12-03');
    // La garantía de A-103 va a custodia; A-104 deja saldo a favor y se le devuelve una parte.
    $charge($this->a103, '2026-12', 10_000, $this->deposits);
    $pay($this->a103, 10_000, '2026-12-04');
    $pay($this->a104, 20_000, '2026-12-06');
    ($this->inCondo)(fn () => app(RegisterRefund::class)->handle(Payment::query()->where('unit_id', $this->a104->id)->sole(), [
        'method' => PaymentMethod::Cash, 'amount' => 5_000, 'refunded_on' => CarbonImmutable::parse('2026-12-10'), 'reason' => 'Pagó de más',
    ]));
    $spend($this->services, '2026-12-08', 38_500, [
        'supplier_id' => $this->light->id, 'invoice_number' => 'F-12', 'invoice_nit' => '1000000017', 'invoice_authorization' => 'CUF-12',
    ]);
    $spend($this->maintenance, '2026-12-03', 4_500);
    $twice = $spend($this->maintenance, '2026-12-03', 52_000, ['invoice_number' => 'F-99']);
    ($this->inCondo)(fn () => app(VoidExpense::class)->handle($twice, 'Cargado dos veces'));

    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
    $this->props = function (string $url, string $component, CondominiumRole $role = CondominiumRole::Accountant): array {
        $props = [];
        ($this->as)($role)->get($url)->assertOk()
            ->assertInertia(function (Assert $page) use (&$props, $component) {
                $page->component($component);
                $props = $page->toArray()['props'];
            });

        return $props;
    };
    $this->sheet = function (TestResponse $response): array {
        $rows = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false);

        return ['filters' => $rows[1][0], 'header' => $rows[4], 'rows' => array_values(array_filter(array_slice($rows, 5), fn (array $row) => array_filter($row, fn ($cell) => $cell !== null) !== []))];
    };
    $this->month = fn (array $line, int $month) => $line['values'][$month - 1];
});

describe('ingresos y egresos', function () {
    it('arma el año por cuenta, con lo que quedó a cuenta, los reintegros y la custodia aparte', function () {
        $props = ($this->props)('/condominio/cobranza/reportes/ingresos-y-egresos?year=2026', 'condominium/billing/reports/income-expenses');
        $income = collect($props['income'])->keyBy('account');
        $expen = $income->get('EXPEN · '.$this->expen->name);
        $water = $income->get('AGUA · Consumo de agua');

        expect($props['year'])->toBe(2026)
            ->and($props['months'])->toHaveCount(12)
            ->and($props['months'][11])->toBe('2026-12')
            // EXPEN: noviembre 300 de A-101 + 30 a cuenta de A-102 aplicados; diciembre 270.
            ->and(($this->month)($expen, 11))->toBe(33_000)
            ->and(($this->month)($expen, 12))->toBe(27_000)
            ->and($expen['total'])->toBe(60_000)
            ->and($expen['previous'])->toBe(30_000)
            ->and($water['total'])->toBe(5_000)
            // A cuenta: noviembre quedó en 0 (se aplicó); diciembre, los 200 de A-104.
            ->and(($this->month)($props['credit'], 11))->toBe(0)
            ->and(($this->month)($props['credit'], 12))->toBe(20_000)
            ->and(($this->month)($props['refunds'], 12))->toBe(-5_000)
            ->and(($this->month)($props['income_total'], 11))->toBe(38_000)
            ->and(($this->month)($props['income_total'], 12))->toBe(42_000)
            ->and($props['income_total']['total'])->toBe(80_000)
            ->and($props['income_total']['previous'])->toBe(30_000)
            ->and($props['custody'])->toHaveCount(1)
            ->and($props['custody'][0]['total'])->toBe(10_000);

        // Ingresos + custodia = abonos − reintegros del año.
        expect($props['income_total']['total'] + $props['custody'][0]['total'])->toBe(30_000 + 8_000 + 27_000 + 10_000 + 20_000 - 5_000);

        $expenses = collect($props['expenses'])->keyBy('account');
        expect($expenses->keys()->all())->toBe(['MANT · Mantenimiento', 'SERV · Servicios básicos'])
            ->and($expenses->get('MANT · Mantenimiento')['total'])->toBe(4_500)
            ->and($expenses->get('SERV · Servicios básicos')['previous'])->toBe(30_000)
            ->and($props['expense_total']['total'])->toBe(81_500)
            ->and(($this->month)($props['result'], 12))->toBe(42_000 - 43_000)
            ->and($props['result']['total'])->toBe(-1_500)
            ->and($props['result']['previous'])->toBe(0);
    });

    it('un año futuro o raro vuelve al actual; el anterior se puede ver', function () {
        expect(($this->props)('/condominio/cobranza/reportes/ingresos-y-egresos?year=2027', 'condominium/billing/reports/income-expenses')['year'])->toBe(2026)
            ->and(($this->props)('/condominio/cobranza/reportes/ingresos-y-egresos?year=abc', 'condominium/billing/reports/income-expenses')['year'])->toBe(2026);

        $props = ($this->props)('/condominio/cobranza/reportes/ingresos-y-egresos?year=2025', 'condominium/billing/reports/income-expenses');
        expect($props['income_total']['total'])->toBe(30_000)
            ->and($props['expense_total']['total'])->toBe(30_000)
            ->and($props['custody'])->toBe([]);
    });

    it('exporta el año con los totales armados', function () {
        $sheet = ($this->sheet)(($this->as)(CondominiumRole::Accountant)->get('/condominio/exportaciones/nueva/billing.income-expenses?format=xlsx&year=2026'));

        expect($sheet['filters'])->toContain('Año 2026, comparado con 2025')
            ->and($sheet['header'][0])->toBe('Concepto')
            ->and($sheet['header'][13])->toBe('Total')
            ->and($sheet['header'][14])->toBe('Año anterior')
            ->and(array_column($sheet['rows'], 0))->toBe([
                'Ingresos', 'AGUA · Consumo de agua', 'EXPEN · '.$this->expen->name, 'A cuenta (saldo a favor)', 'Reintegros', 'Total ingresos',
                'Egresos', 'MANT · Mantenimiento', 'SERV · Servicios básicos', 'Total egresos', 'Resultado (ingresos − egresos)',
                'En custodia (garantías; no son ingreso)', $this->deposits->code.' · '.$this->deposits->name,
            ]);

        $total = collect($sheet['rows'])->firstWhere(0, 'Total ingresos');
        expect((float) $total[13])->toBe(800.0);
    });
});

describe('gastos por proveedor y por cuenta', function () {
    it('agrupa los del rango sin los anulados, con su parte del total', function () {
        $props = ($this->props)('/condominio/cobranza/reportes/gastos?from=2026-12-01&to=2026-12-31', 'condominium/billing/reports/expenses');

        expect($props['filters'])->toBe(['from' => '2026-12-01', 'to' => '2026-12-31'])
            ->and($props['totals'])->toBe(['count' => 2, 'amount' => 43_000])
            ->and($props['suppliers'])->toBe([
                ['id' => $this->light->id, 'name' => 'Electricidad del Valle', 'count' => 1, 'amount' => 38_500, 'share' => 8953],
                ['id' => null, 'name' => 'Sin proveedor', 'count' => 1, 'amount' => 4_500, 'share' => 1046],
            ])
            ->and(array_column($props['accounts'], 'name'))->toBe(['SERV · Servicios básicos', 'MANT · Mantenimiento']);
    });

    it('sin fechas usa el mes en curso; al revés las da vuelta', function () {
        expect(($this->props)('/condominio/cobranza/reportes/gastos', 'condominium/billing/reports/expenses')['filters'])->toBe(['from' => '2026-12-01', 'to' => '2026-12-31'])
            ->and(($this->props)('/condominio/cobranza/reportes/gastos?from=2026-12-31&to=2026-11-01', 'condominium/billing/reports/expenses')['totals'])->toBe(['count' => 3, 'amount' => 81_500]);
    });

    it('exporta por proveedor, por cuenta y el libro de compras', function () {
        $as = ($this->as)(CondominiumRole::Accountant);
        $suppliers = ($this->sheet)($as->get('/condominio/exportaciones/nueva/billing.expense-breakdown?format=xlsx&from=2026-12-01&to=2026-12-31'));
        $accounts = ($this->sheet)($as->get('/condominio/exportaciones/nueva/billing.expense-breakdown?format=xlsx&by=account&from=2026-12-01&to=2026-12-31'));
        $book = ($this->sheet)($as->get('/condominio/exportaciones/nueva/billing.purchase-book?format=xlsx&from=2026-11-01&to=2026-12-31'));

        expect($suppliers['header'])->toBe(['Proveedor', 'Egresos', 'Monto', '% del total'])
            ->and(array_column($suppliers['rows'], 0))->toBe(['Electricidad del Valle', 'Sin proveedor', 'Total'])
            ->and($suppliers['rows'][0][3])->toBe('89,53 %')
            ->and($accounts['header'][0])->toBe('Cuenta')
            ->and($book['filters'])->toContain('Del 01/11/2026 al 31/12/2026')
            // RE6: las columnas del Registro de Compras del SIAT, en su orden; al final, el egreso.
            ->and($book['header'])->toBe([
                'N.º', 'Especificación', 'NIT del proveedor', 'Razón social del proveedor', 'Código de autorización', 'Número de factura',
                'Número DUI/DIM', 'Fecha de la factura', 'Importe total de la compra', 'Importe ICE', 'Importe IEHD', 'Importe IPJ', 'Tasas',
                'Otros no sujetos a crédito fiscal', 'Importes exentos', 'Compras gravadas a tasa cero', 'Subtotal',
                'Descuentos, bonificaciones y rebajas', 'Importe gift card', 'Importe base para crédito fiscal', 'Crédito fiscal',
                'Tipo de compra', 'Código de control', 'Egreso', 'Detalle',
            ])
            // Solo con factura y sin el anulado; sin NIT en la factura, el del proveedor.
            ->and(array_column($book['rows'], 5))->toBe(['F-11', 'F-12', null])
            ->and($book['rows'][0][2])->toBe('1000000017')
            ->and($book['rows'][1][4])->toBe('CUF-12')
            ->and(array_slice($book['rows'][1], 0, 2))->toBe([2, 1])
            ->and($book['rows'][1][6])->toBe('0')
            // Bs. 385: sin importes que restar, la base es el total y el crédito fiscal, el 13 %.
            ->and(array_slice($book['rows'][1], 8, 13))->toBe([385, 0, 0, 0, 0, 0, 0, 0, 385, 0, 0, 385, 50.05])
            ->and(array_slice($book['rows'][1], 21, 2))->toBe([1, '0'])
            // El total suma el importe, el subtotal, la base y el crédito fiscal.
            ->and([$book['rows'][2][8], $book['rows'][2][16], $book['rows'][2][19], $book['rows'][2][20]])->toBe(['=SUM(I6:I7)', '=SUM(Q6:Q7)', '=SUM(T6:T7)', '=SUM(U6:U7)']);
    });

    it('el archivo para el SIAT lleva solo la plantilla: encabezados oficiales y una fila por factura', function () {
        $response = ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/reportes/gastos/siat?from=2026-11-01&to=2026-12-31')
            ->assertOk()->assertDownload('registro-de-compras-siat-2026-11-01-al-2026-12-31.xlsx');
        $file = $response->baseResponse->getFile()->getPathname();
        $sheet = IOFactory::load($file)->getActiveSheet();
        $rows = $sheet->toArray(null, false, false);
        // En las pruebas la respuesta no se envía: se borra acá.
        @unlink($file);

        expect($rows)->toHaveCount(3)
            ->and($rows[0])->toBe(SiatPurchaseFile::HEADERS)
            ->and($rows[0])->toHaveCount(23)
            ->and($rows[0][0])->toBe('N°')->and($rows[0][19])->toBe('IMPORTE BASE CF')
            // Sin columnas propias ni totales: 23 columnas en cada fila.
            ->and($sheet->getHighestDataColumn())->toBe('W')
            ->and(array_slice($rows[2], 0, 8))->toBe([2, 1, '1000000017', 'Electricidad del Valle', 'CUF-12', 'F-12', '0', '08/12/2026'])
            ->and(array_slice($rows[2], 8, 13))->toEqual([385, 0, 0, 0, 0, 0, 0, 0, 385, 0, 0, 385, 50.05])
            ->and(array_slice($rows[2], 21))->toBe([1, '0'])
            ->and($sheet->getCell('C2')->getDataType())->toBe('s')
            ->and($sheet->getStyle('I2')->getNumberFormat()->getFormatCode())->toBe('0.00');

        // Las que el SIAT rechazaría salen igual, y la pantalla dice por qué.
        $siat = ($this->props)('/condominio/cobranza/reportes/gastos?from=2026-11-01&to=2026-12-31', 'condominium/billing/reports/expenses')['siat'];
        expect($siat['invoices'])->toBe(2)
            ->and(array_column($siat['issues'], 'invoice'))->toBe(['F-11', 'F-12'])
            ->and($siat['issues'][0]['problems'])->toBe(['Falta el código de autorización o CUF.', 'El número de factura lleva solo números, hasta 20.'])
            ->and($siat['issues'][1]['problems'])->toBe(['El número de factura lleva solo números, hasta 20.']);

        // Es de quien ve los egresos.
        ($this->as)(CondominiumRole::Guard)->get('/condominio/cobranza/reportes/gastos/siat')->assertForbidden();
    });

    it('el libro de compras en PDF lleva solo las columnas con datos', function () {
        $seen = [];
        View::composer('exports::table', function ($view) use (&$seen) {
            $seen = ['columns' => array_map(fn (ExportColumn $column) => $column->label, $view->getData()['columns']), 'footer' => $view->getData()['footer']];
        });

        ($this->as)(CondominiumRole::Accountant)->get('/condominio/exportaciones/nueva/billing.purchase-book?format=pdf&from=2026-11-01&to=2026-12-31')->assertOk();

        expect($seen['columns'])->toBe([
            'N.º', 'NIT del proveedor', 'Razón social del proveedor', 'Código de autorización', 'Número de factura', 'Fecha de la factura',
            'Importe total de la compra', 'Importe base para crédito fiscal', 'Crédito fiscal', 'Egreso',
        ])
            ->and(array_slice($seen['footer'], 6, 3))->toBe(['Bs. 770,00', 'Bs. 770,00', 'Bs. 100,10']);
    });
});

describe('libro por cuenta', function () {
    it('lista los cobros aplicados y los egresos del rango, por cuenta y fecha', function () {
        $props = ($this->props)('/condominio/cobranza/reportes/libro-por-cuenta?from=2026-12-01&to=2026-12-31', 'condominium/billing/reports/account-book');
        $rows = $props['rows']['data'];

        expect(array_map(fn (array $row) => [$row['account'], $row['kind'], $row['party'], $row['income'], $row['expense']], $rows))->toBe([
            ['EXPEN · '.$this->expen->name, 'payment', 'A-102', 27_000, 0],
            [$this->deposits->code.' · '.$this->deposits->name, 'payment', 'A-103', 10_000, 0],
            ['MANT · Mantenimiento', 'expense', null, 0, 4_500],
            ['SERV · Servicios básicos', 'expense', 'Electricidad del Valle', 0, 38_500],
        ])
            ->and($rows[0]['document'])->toStartWith('Recibo 0000')
            ->and($rows[0]['detail'])->toBe('Cargo 2026-12')
            ->and($rows[3]['document'])->toBe('E-0003')
            ->and($props['totals'])->toBe(['income' => 37_000, 'expense' => 43_000, 'count' => 4]);
    });

    it('filtra por cuenta y busca por vivienda o detalle', function () {
        $props = ($this->props)("/condominio/cobranza/reportes/libro-por-cuenta?from=2026-11-01&to=2026-11-30&account={$this->expen->id}", 'condominium/billing/reports/account-book');

        // Lo a cuenta de A-102 de noviembre, aplicado al cargo de diciembre, queda con la fecha del abono.
        expect(array_map(fn (array $row) => [$row['date'], $row['party'], $row['income'], $row['detail']], $props['rows']['data']))->toBe([
            ['2026-11-05', 'A-101', 30_000, 'Cargo 2026-11'],
            ['2026-11-20', 'A-102', 3_000, 'Cargo 2026-12'],
        ]);

        $search = ($this->props)('/condominio/cobranza/reportes/libro-por-cuenta?from=2026-12-01&to=2026-12-31&q=a-103', 'condominium/billing/reports/account-book');
        expect($search['totals'])->toBe(['income' => 10_000, 'expense' => 0, 'count' => 1]);
    });

    it('exporta el libro', function () {
        $sheet = ($this->sheet)(($this->as)(CondominiumRole::Accountant)->get("/condominio/exportaciones/nueva/billing.account-book?format=xlsx&from=2026-12-01&to=2026-12-31&account={$this->maintenance->id}"));

        expect($sheet['header'])->toBe(['Cuenta', 'Fecha', 'Movimiento', 'Comprobante', 'Vivienda o proveedor', 'Detalle', 'Ingreso', 'Egreso'])
            ->and($sheet['filters'])->toContain('Del 01/12/2026 al 31/12/2026')
            ->and(array_column($sheet['rows'], 3))->toBe(['E-0004', null]);
    });
});

it('los reportes financieros son para quien ve la cobranza', function (CondominiumRole $role, int $status) {
    $as = ($this->as)($role);

    foreach (['ingresos-y-egresos', 'gastos', 'libro-por-cuenta'] as $report) {
        $as->get("/condominio/cobranza/reportes/{$report}")->assertStatus($status);
    }

    foreach (['billing.income-expenses', 'billing.expense-breakdown', 'billing.account-book', 'billing.purchase-book'] as $type) {
        $as->get("/condominio/exportaciones/nueva/{$type}?format=xlsx")->assertStatus($status);
    }
})->with([
    'administración' => [CondominiumRole::Admin, 200],
    'directorio' => [CondominiumRole::Board, 200],
    'contador' => [CondominiumRole::Accountant, 200],
    'propietario' => [CondominiumRole::Owner, 403],
    'guardia' => [CondominiumRole::Guard, 403],
]);

it('no mezcla otro condominio', function () {
    $other = Condominium::factory()->create();
    app(EnsureSystemAccounts::class)->handle($other->id);
    $this->tenant->run($other->id, function () {
        $unit = Unit::factory()->create();
        $expen = Account::query()->where('code', 'EXPEN')->sole();
        app(CreateCharge::class)->handle($expen, [
            'unit_id' => $unit->id, 'concept' => 'Ajeno', 'amount' => 99_000,
            'period' => CarbonImmutable::parse('2026-12-01'), 'due_date' => CarbonImmutable::parse('2026-12-10'),
        ]);
        app(RegisterPayment::class)->handle(['unit_id' => $unit->id, 'method' => PaymentMethod::Cash, 'amount' => 99_000, 'paid_on' => CarbonImmutable::parse('2026-12-02')]);
        app(RegisterExpense::class)->handle([
            'account_id' => Account::factory()->create(['type' => AccountType::Expense])->id, 'spent_on' => CarbonImmutable::parse('2026-12-02'),
            'description' => 'Ajeno', 'amount' => 99_000, 'method' => ExpenseMethod::Cash,
        ]);
    });

    $props = ($this->props)('/condominio/cobranza/reportes/ingresos-y-egresos?year=2026', 'condominium/billing/reports/income-expenses');
    expect($props['income_total']['total'])->toBe(80_000)
        ->and($props['expense_total']['total'])->toBe(81_500);

    $book = ($this->props)('/condominio/cobranza/reportes/libro-por-cuenta?from=2026-12-01&to=2026-12-31', 'condominium/billing/reports/account-book');
    expect($book['totals']['count'])->toBe(4);
});

it('indicadores enlaza los reportes financieros', function () {
    ($this->as)(CondominiumRole::Board)->get('/condominio/cobranza/indicadores')
        ->assertInertia(fn (Assert $page) => $page->where('can.finance', true));
});
