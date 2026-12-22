<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Actions\RegisterRefund;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Support\SystemAccounts;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
 * RE2: antigüedad de la deuda por vivienda (REP-03) y cobranza del mes (REP-04). Criterio de
 * terminado: los mismos números que los indicadores y el panel.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->a101, $this->a102, $this->a103, $this->a104, $this->a105] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101', 'aliquot' => '20']),
        Unit::factory()->create(['code' => 'A-102', 'aliquot' => '20']),
        Unit::factory()->create(['code' => 'A-103', 'aliquot' => '20']),
        Unit::factory()->create(['code' => 'A-104', 'aliquot' => '20']),
        Unit::factory()->create(['code' => 'A-105', 'aliquot' => '20']),
    ]);
    [$this->expen, $this->water, $this->deposits] = ($this->inCondo)(fn () => [
        Account::query()->where('code', 'EXPEN')->sole(),
        Account::factory()->create(['code' => 'AGUA', 'name' => 'Consumo de agua']),
        app(EnsureSystemAccounts::class)->onDemand(SystemAccounts::DEPOSITS),
    ]);

    $this->charge = fn (Unit $unit, string $month, int $amount, ?string $due = null, ?Account $account = null) => ($this->inCondo)(
        fn () => app(CreateCharge::class)->handle($account ?? $this->expen, [
            'unit_id' => $unit->id, 'concept' => 'Cargo '.$month, 'amount' => $amount,
            'period' => CarbonImmutable::parse($month.'-01'), 'due_date' => CarbonImmutable::parse($due ?? $month.'-10'),
        ]),
    );
    $this->pay = fn (Unit $unit, int $amount, string $paidOn, PaymentMethod $method = PaymentMethod::Cash) => ($this->inCondo)(fn () => app(RegisterPayment::class)->handle([
        'unit_id' => $unit->id, 'method' => $method, 'amount' => $amount, 'paid_on' => CarbonImmutable::parse($paidOn),
    ]));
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

        return ['filters' => $rows[1][0], 'header' => $rows[4], 'rows' => array_values(array_filter(array_slice($rows, 5), fn (array $row) => array_filter($row) !== []))];
    };
});

describe('antigüedad de la deuda', function () {
    beforeEach(function () {
        // A-101 debe octubre (67 días), noviembre (36) y diciembre (6).
        foreach (['2026-10', '2026-11', '2026-12'] as $month) {
            ($this->charge)($this->a101, $month, 30_000);
        }
        // A-102 debe lo que falta de agosto (128 días) y el agua que todavía no venció.
        ($this->charge)($this->a102, '2026-08', 20_000);
        ($this->pay)($this->a102, 5_000, '2026-08-10');
        ($this->charge)($this->a102, '2026-12', 5_000, '2026-12-20', $this->water);
        // A-103 pagó todo: no aparece. A-104 no tiene cargos.
        ($this->charge)($this->a103, '2026-12', 30_000);
        ($this->pay)($this->a103, 30_000, '2026-12-05');
    });

    it('reparte la deuda de cada vivienda por tramo, lo más viejo primero', function () {
        $props = ($this->props)('/condominio/cobranza/reportes/antiguedad', 'condominium/billing/reports/aging');

        expect(collect($props['rows']['data'])->map(fn (array $row) => [$row['code'], $row['buckets'], $row['total']])->all())->toBe([
            ['A-102', ['not_due' => 5_000, 'd30' => 0, 'd60' => 0, 'd90' => 0, 'd90_plus' => 15_000], 20_000],
            ['A-101', ['not_due' => 0, 'd30' => 30_000, 'd60' => 30_000, 'd90' => 30_000, 'd90_plus' => 0], 90_000],
        ])
            ->and($props['totals'])->toBe(['not_due' => 5_000, 'd30' => 30_000, 'd60' => 30_000, 'd90' => 30_000, 'd90_plus' => 15_000, 'total' => 110_000])
            ->and(collect($props['buckets'])->pluck('label')->all())->toBe(['Por vencer', '1 a 30 días', '31 a 60 días', '61 a 90 días', 'Más de 90 días']);
    });

    it('suma por tramo lo mismo que los indicadores', function (string $query) {
        $props = ($this->props)('/condominio/cobranza/reportes/antiguedad'.$query, 'condominium/billing/reports/aging');
        $indicators = ($this->props)('/condominio/cobranza/indicadores'.$query, 'condominium/billing/indicators');

        foreach ($indicators['aging'] as $bucket) {
            expect($props['totals'][$bucket['key']])->toBe($bucket['amount']);
        }

        expect($props['totals']['total'])->toBe($indicators['debts']['debt']);
    })->with([
        'todas las cuentas' => [''],
        'una cuenta' => fn () => '?account='.$this->water->id,
    ]);

    it('filtra por cuenta, por antigüedad mínima y por búsqueda', function (Closure $query, array $expected) {
        $props = ($this->props)('/condominio/cobranza/reportes/antiguedad?'.http_build_query($query($this)), 'condominium/billing/reports/aging');

        expect(collect($props['rows']['data'])->pluck('code')->all())->toBe($expected);
    })->with([
        'agua' => [fn ($test) => ['account' => $test->water->id], ['A-102']],
        'más de 90 días' => [fn () => ['older_than' => 'd90_plus'], ['A-102']],
        'más de 30 días' => [fn () => ['older_than' => 'd60'], ['A-102', 'A-101']],
        'con algo vencido, agua' => [fn ($test) => ['older_than' => 'd30', 'account' => $test->water->id], []],
        'búsqueda' => [fn () => ['q' => '101'], ['A-101']],
        'por total' => [fn () => ['sort' => 'total', 'direction' => 'desc'], ['A-101', 'A-102']],
    ]);

    it('exporta a Excel con los tramos', function () {
        $sheet = ($this->sheet)(($this->as)(CondominiumRole::Admin)->get('/condominio/exportaciones/nueva/billing.debt-aging?format=xlsx&older_than=d60'));

        expect($sheet['filters'])->toContain('Al 16/12/2026')
            ->and($sheet['filters'])->toContain('Vencido hace más de 30 días')
            ->and($sheet['header'])->toBe(['Unidad', 'Responsable de pago', 'Por vencer', '1 a 30 días', '31 a 60 días', '61 a 90 días', 'Más de 90 días', 'Deuda total'])
            ->and(array_column($sheet['rows'], 0))->toBe(['A-102', 'A-101', 'Total']);
    });
});

describe('cobranza del mes', function () {
    beforeEach(function () {
        // Diciembre: EXPEN a A-101 (no pagó) y A-103 (pagó por transferencia), agua a A-102 y una garantía.
        ($this->charge)($this->a101, '2026-11', 30_000);
        ($this->charge)($this->a101, '2026-12', 30_000);
        ($this->charge)($this->a103, '2026-12', 30_000);
        ($this->charge)($this->a102, '2026-12', 5_000, '2026-12-20', $this->water);
        ($this->charge)($this->a104, '2026-12', 10_000, null, $this->deposits);
        ($this->pay)($this->a103, 30_000, '2026-12-05', PaymentMethod::Transfer);
        // A-101 paga en diciembre la mitad de noviembre: entra en el mes, pero no en los cargos del mes.
        ($this->pay)($this->a101, 15_000, '2026-12-08');
        // A-105 deja saldo a favor por QR y se le devuelve una parte en efectivo.
        ($this->pay)($this->a105, 20_000, '2026-12-01', PaymentMethod::Qr);
        ($this->inCondo)(fn () => app(RegisterRefund::class)->handle(Payment::query()->where('unit_id', $this->a105->id)->sole(), [
            'method' => PaymentMethod::Cash, 'amount' => 5_000, 'refunded_on' => CarbonImmutable::parse('2026-12-10'), 'reason' => 'Pagó de más',
        ]));
    });

    it('muestra los cargos del mes por cuenta, con las garantías aparte', function () {
        $props = ($this->props)('/condominio/cobranza/reportes/cobranza-del-mes', 'condominium/billing/reports/collection');

        expect($props['period'])->toBe('2026-12')
            ->and(collect($props['accounts'])->map(fn (array $row) => [explode(' ', $row['account'])[0], $row['units'], $row['units_unpaid'], $row['issued'], $row['collected'], $row['pending'], $row['rate']])->all())->toBe([
                ['AGUA', 1, 1, 5_000, 0, 5_000, 0],
                ['EXPEN', 2, 1, 60_000, 30_000, 30_000, 50],
            ])
            ->and($props['account_totals'])->toBe(['issued' => 65_000, 'collected' => 30_000, 'pending' => 35_000, 'rate' => 46])
            ->and(collect($props['custody'])->pluck('issued', 'account')->all())->toBe(['GARAN · '.$this->deposits->name => 10_000]);
    });

    it('muestra lo cobrado en el mes por medio de pago, menos los reintegros', function () {
        $props = ($this->props)('/condominio/cobranza/reportes/cobranza-del-mes', 'condominium/billing/reports/collection');

        expect(collect($props['methods'])->map(fn (array $row) => [$row['label'], $row['payments'], $row['received'], $row['refunded'], $row['net']])->all())->toBe([
            ['Efectivo', 1, 15_000, 5_000, 10_000],
            ['Transferencia', 1, 30_000, 0, 30_000],
            ['QR', 1, 20_000, 0, 20_000],
        ])
            ->and($props['method_totals'])->toBe(['payments' => 3, 'received' => 65_000, 'refunded' => 5_000, 'net' => 60_000]);
    });

    it('da los mismos números que el panel', function () {
        $props = ($this->props)('/condominio/cobranza/reportes/cobranza-del-mes', 'condominium/billing/reports/collection');
        $dashboard = collect(($this->props)('/dashboard', 'dashboard', CondominiumRole::Admin)['indicators'])
            ->flatMap(fn (array $group) => $group['items'])->keyBy('key');

        expect($dashboard['collected_month']['value'])->toBe($props['method_totals']['net'])
            ->and($dashboard['collection_rate']['value'])->toBe($props['account_totals']['rate'])
            ->and($dashboard['collection_rate']['href'])->toEndWith('/condominio/cobranza/reportes/cobranza-del-mes');
    });

    it('muestra otro mes', function () {
        $props = ($this->props)('/condominio/cobranza/reportes/cobranza-del-mes?period=2026-11', 'condominium/billing/reports/collection');

        expect($props['period'])->toBe('2026-11')
            ->and(collect($props['accounts'])->map(fn (array $row) => [$row['issued'], $row['collected'], $row['rate']])->all())->toBe([[30_000, 15_000, 50]])
            ->and($props['methods'])->toBe([]);
    });

    it('con un mes inválido muestra el mes en curso', function () {
        expect(($this->props)('/condominio/cobranza/reportes/cobranza-del-mes?period=2026-13', 'condominium/billing/reports/collection')['period'])->toBe('2026-12');
    });

    it('exporta las dos tablas', function () {
        $accounts = ($this->sheet)(($this->as)(CondominiumRole::Admin)->get('/condominio/exportaciones/nueva/billing.collection-accounts?format=xlsx&period=2026-12'));
        $methods = ($this->sheet)(($this->as)(CondominiumRole::Admin)->get('/condominio/exportaciones/nueva/billing.collection-methods?format=xlsx&period=2026-12'));

        expect($accounts['filters'])->toContain('Cargos de 12/2026')
            ->and(array_column($accounts['rows'], 0))->toBe(['AGUA · Consumo de agua', 'EXPEN · '.$this->expen->name, 'Total'])
            ->and($methods['header'])->toBe(['Medio de pago', 'Abonos', 'Recibido', 'Reintegrado', 'Neto'])
            ->and(array_column($methods['rows'], 0))->toBe(['Efectivo', 'Transferencia', 'QR', 'Total']);
    });
});

it('los reportes son para quien ve la cobranza', function (CondominiumRole $role, int $status) {
    $as = ($this->as)($role);

    $as->get('/condominio/cobranza/reportes/antiguedad')->assertStatus($status);
    $as->get('/condominio/cobranza/reportes/cobranza-del-mes')->assertStatus($status);
    $as->get('/condominio/exportaciones/nueva/billing.debt-aging?format=xlsx')->assertStatus($status);
    $as->get('/condominio/exportaciones/nueva/billing.collection-methods?format=xlsx')->assertStatus($status);
})->with([
    'administración' => [CondominiumRole::Admin, 200],
    'directorio' => [CondominiumRole::Board, 200],
    'contador' => [CondominiumRole::Accountant, 200],
    'guardia' => [CondominiumRole::Guard, 403],
    'propietario' => [CondominiumRole::Owner, 403],
]);
