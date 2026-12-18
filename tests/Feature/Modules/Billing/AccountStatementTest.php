<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Actions\RegisterRefund;
use App\Modules\Billing\Actions\VoidCharge;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Support\AccountStatement;
use App\Modules\Billing\Support\LedgerBalance;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * H4 (BIL-14): estado de cuenta de una vivienda. Criterio de terminado: saldo inicial, movimientos
 * y saldo final cuadran con el libro.
 */

beforeEach(function () {
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['name' => 'Torres del Sol', 'timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    $this->a101 = ($this->inCondo)(fn () => Unit::factory()->create(['code' => 'A-101']));
    [$this->expen, $this->water] = ($this->inCondo)(fn () => [
        Account::query()->where('code', 'EXPEN')->sole(),
        Account::factory()->create(['code' => 'AGUA', 'name' => 'Consumo de agua']),
    ]);
    ($this->inCondo)(fn () => app(AddResident::class)->handle($this->a101, [
        'name' => 'Rosa Quispe', 'email' => 'rosa@demo.test', 'relation' => 'owner', 'is_primary' => true, 'is_billing_contact' => true,
    ]));

    $at = fn (string $moment) => $this->travelTo(CarbonImmutable::parse($moment, 'America/La_Paz'));
    $charge = fn (string $month, int $amount, ?Account $account = null, string $concept = '') => ($this->inCondo)(
        fn () => app(CreateCharge::class)->handle($account ?? $this->expen, [
            'unit_id' => $this->a101->id, 'concept' => $concept ?: 'Expensas '.$month, 'amount' => $amount,
            'period' => CarbonImmutable::parse($month.'-01'), 'due_date' => CarbonImmutable::parse($month.'-10'),
        ]),
    );
    $pay = fn (int $amount, string $paidOn) => ($this->inCondo)(fn () => app(RegisterPayment::class)->handle([
        'unit_id' => $this->a101->id, 'method' => PaymentMethod::Transfer, 'amount' => $amount, 'paid_on' => CarbonImmutable::parse($paidOn),
    ]));

    // Octubre: un cargo y un abono que lo cubre y deja 200 a favor.
    $at('2026-10-01 09:00');
    $charge('2026-10', 30_000);
    $at('2026-10-15 18:00');
    $pay(50_000, '2026-10-15');
    // Noviembre: el saldo a favor cubre el agua (pasa de EXPEN a AGUA: no se ve) y parte de las expensas.
    $at('2026-11-01 09:00');
    $charge('2026-11', 15_000, $this->water, 'Agua 2026-11');
    $at('2026-11-05 09:00');
    $charge('2026-11', 30_000);
    // Un cargo cargado por error y anulado.
    $at('2026-11-20 09:00');
    $wrong = $charge('2026-11', 10_000, $this->water, 'Agua duplicada');
    $at('2026-11-21 09:00');
    ($this->inCondo)(fn () => app(VoidCharge::class)->handle($wrong, 'Duplicado', null));
    // Diciembre: un abono que cubre lo que falta y deja 150 a favor; se devuelven 50.
    $at('2026-12-01 10:00');
    $this->december = $pay(40_000, '2026-12-01');
    $at('2026-12-02 10:00');
    ($this->inCondo)(fn () => app(RegisterRefund::class)->handle(Payment::query()->findOrFail($this->december->id), [
        'method' => PaymentMethod::Cash, 'amount' => 5_000, 'refunded_on' => CarbonImmutable::parse('2026-12-02'), 'reason' => 'Pagó de más',
    ]));
    $at('2026-12-16 15:00');

    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
    $this->statement = fn (string $query = '') => (function () use ($query) {
        $props = [];
        ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/estado-de-cuenta/'.$this->a101->id.$query)->assertOk()
            ->assertInertia(function (Assert $page) use (&$props) {
                $page->component('condominium/billing/statements/show');
                $props = $page->toArray()['props'];
            });

        return $props;
    })();
    // El libro, sin pasar por el estado de cuenta: débitos menos créditos antes de un instante.
    $this->ledgerBefore = fn (string $day) => ($this->inCondo)(fn () => (int) LedgerEntry::query()
        ->where('unit_id', $this->a101->id)
        ->where('occurred_at', '<', CarbonImmutable::parse($day, 'America/La_Paz')->utc())
        ->get()
        ->sum(fn (LedgerEntry $entry) => $entry->direction->value === 'debit' ? $entry->amount : -$entry->amount));
});

it('muestra cada movimiento una vez, con el saldo que va quedando', function () {
    $props = ($this->statement)();

    expect($props['filters'])->toBe(['from' => '2026-01-01', 'to' => '2026-12-16'])
        ->and($props['unit'])->toMatchArray(['code' => 'A-101', 'contact' => 'Rosa Quispe'])
        ->and(collect($props['statement']['movements'])->map(fn (array $m) => [$m['date'], $m['description'], $m['debit'], $m['credit'], $m['balance']])->all())
        ->toBe([
            ['2026-10-01', 'EXPEN · Expensas 2026-10', 30_000, 0, 30_000],
            ['2026-10-15', 'Abono N.º 000001 · Transferencia', 0, 50_000, -20_000],
            ['2026-11-01', 'AGUA · Agua 2026-11', 15_000, 0, -5_000],
            ['2026-11-05', 'EXPEN · Expensas 2026-11', 30_000, 0, 25_000],
            ['2026-11-20', 'AGUA · Agua duplicada', 10_000, 0, 35_000],
            ['2026-11-21', 'Anulación: AGUA · Agua duplicada', 0, 10_000, 25_000],
            ['2026-12-01', 'Abono N.º 000002 · Transferencia', 0, 40_000, -15_000],
            ['2026-12-02', 'Reintegro · Pagó de más', 5_000, 0, -10_000],
        ])
        ->and($props['statement'])->toMatchArray(['opening' => 0, 'debits' => 90_000, 'credits' => 100_000, 'closing' => -10_000]);
});

it('cuadra con el libro en cualquier período', function (string $from, string $to) {
    $statement = ($this->statement)("?from={$from}&to={$to}")['statement'];
    $next = CarbonImmutable::parse($to)->addDay()->toDateString();

    expect($statement['opening'])->toBe(($this->ledgerBefore)($from))
        ->and($statement['closing'])->toBe(($this->ledgerBefore)($next))
        ->and($statement['opening'] + $statement['debits'] - $statement['credits'])->toBe($statement['closing'])
        ->and($statement['movements'] === [] ? $statement['opening'] : end($statement['movements'])['balance'])->toBe($statement['closing']);
})->with([
    'todo el año' => ['2026-01-01', '2026-12-16'],
    'noviembre' => ['2026-11-01', '2026-11-30'],
    'un solo día' => ['2026-11-21', '2026-11-21'],
    'desde mitad de octubre' => ['2026-10-15', '2026-12-01'],
    'sin movimientos' => ['2026-12-10', '2026-12-16'],
]);

it('cerrando hoy, el saldo final es el saldo de la vivienda en el libro', function () {
    expect(($this->statement)()['statement']['closing'])
        ->toBe(($this->inCondo)(fn () => LedgerBalance::forUnit($this->a101->id)));
});

it('avisa lo asentado después del cierre, y con eso da el saldo del libro', function () {
    // Enero generado por adelantado: su asiento lleva el 1 de enero (como en GenerateCharges).
    $this->travelTo(CarbonImmutable::parse('2027-01-01 00:00', 'America/La_Paz'));
    ($this->inCondo)(fn () => app(CreateCharge::class)->handle($this->expen, [
        'unit_id' => $this->a101->id, 'concept' => 'Expensas 2027-01', 'amount' => 30_000,
        'period' => CarbonImmutable::parse('2027-01-01'), 'due_date' => CarbonImmutable::parse('2027-01-10'),
    ]));
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));

    $statement = ($this->statement)()['statement'];

    expect($statement['closing'])->toBe(-10_000)
        ->and($statement['after'])->toBe(30_000) // enero; el saldo a favor que lo cubre ya estaba en el libro
        ->and($statement['closing'] + $statement['after'])->toBe(($this->inCondo)(fn () => LedgerBalance::forUnit($this->a101->id)));
});

it('el pase del saldo a favor entre cuentas no es un movimiento de la vivienda', function () {
    $reclassified = ($this->inCondo)(fn () => LedgerEntry::query()->where('description', 'like', 'Saldo a favor aplicado%')->count());
    $statement = ($this->inCondo)(fn () => AccountStatement::forUnit($this->a101->id, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-01'), 'America/La_Paz'));

    expect($reclassified)->toBe(2)
        ->and(array_column($statement['movements'], 'description'))->toBe(['AGUA · Agua 2026-11']);
});

it('usa los días del condominio', function () {
    // Un abono de hoy a las 22:00 en La Paz ya es mañana en UTC: igual es de hoy.
    $this->travelTo(CarbonImmutable::parse('2026-12-16 22:00', 'America/La_Paz'));
    ($this->inCondo)(fn () => app(RegisterPayment::class)->handle([
        'unit_id' => $this->a101->id, 'method' => PaymentMethod::Cash, 'amount' => 1_000, 'paid_on' => CarbonImmutable::parse('2026-12-16'),
    ]));

    $movements = ($this->statement)('?from=2026-12-16&to=2026-12-16')['statement']['movements'];

    expect($movements)->toHaveCount(1)
        ->and($movements[0]['date'])->toBe('2026-12-16');
});

it('ignora fechas inválidas y un desde posterior al hasta', function (string $query, array $expected) {
    expect(($this->statement)($query)['filters'])->toBe($expected);
})->with([
    'fechas que no existen' => ['?from=2026-02-30&to=hoy', ['from' => '2026-01-01', 'to' => '2026-12-16']],
    'otro formato' => ['?from=01/11/2026', ['from' => '2026-01-01', 'to' => '2026-12-16']],
    'desde después del hasta' => ['?from=2026-12-01&to=2026-11-30', ['from' => '2026-01-01', 'to' => '2026-11-30']],
]);

it('baja el estado de cuenta en PDF', function () {
    $response = ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/estado-de-cuenta/'.$this->a101->id.'/pdf?from=2026-11-01&to=2026-11-30');

    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->headers->get('content-disposition'))->toContain('estado-de-cuenta-A-101-2026-11-01-2026-11-30.pdf')
        ->and(substr((string) $response->getContent(), 0, 4))->toBe('%PDF');
});

it('el PDF muestra los mismos saldos', function () {
    $html = view('billing::statements.unit', [
        'condominium' => ['name' => 'Torres del Sol', 'address' => null],
        'unit' => ['code' => 'A-101', 'type_label' => 'Departamento', 'contact' => 'Rosa Quispe'],
        'from' => '01/11/2026', 'to' => '30/11/2026',
        'opening' => 'Bs. -200,00', 'closing' => 'Bs. 250,00', 'debits' => 'Bs. 550,00', 'credits' => 'Bs. 100,00',
        'closingInFavor' => false,
        'after' => 'Bs. 300,00', 'ledger' => 'Bs. 550,00',
        'movements' => [['date' => '01/11/2026', 'description' => 'AGUA · Agua 2026-11', 'debit' => 'Bs. 150,00', 'credit' => '', 'balance' => 'Bs. -50,00']],
        'issuedAt' => '16/12/2026 15:00',
    ])->render();

    expect($html)->toContain('Del 01/11/2026 al 30/11/2026')
        ->toContain('Rosa Quispe')
        ->toContain('AGUA · Agua 2026-11')
        ->toContain('Bs. -200,00')
        ->toContain('Bs. 250,00')
        ->toContain('Después del 30/11/2026 hay movimientos por Bs. 300,00');
});

it('directorio lo ve; guardia y propietario no entran', function () {
    $url = '/condominio/cobranza/estado-de-cuenta/'.$this->a101->id;

    ($this->as)(CondominiumRole::Board)->get($url)->assertOk();
    ($this->as)(CondominiumRole::Board)->get($url.'/pdf')->assertOk();
    ($this->as)(CondominiumRole::Guard)->get($url)->assertForbidden();
    ($this->as)(CondominiumRole::Owner)->get($url.'/pdf')->assertForbidden();
});

it('una vivienda de otro condominio no existe acá', function () {
    $other = Condominium::factory()->create();
    $unit = $this->tenant->run($other->id, fn () => Unit::factory()->create(['code' => 'A-101']));

    ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/estado-de-cuenta/'.$unit->id)->assertNotFound();
    ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/estado-de-cuenta/'.$unit->id.'/pdf')->assertNotFound();
});

it('el estado de deudas lleva al estado de cuenta de cada unidad', function () {
    ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/abonos/estado-de-deudas')
        ->assertInertia(fn (Assert $page) => $page->where('rows.data.0.unit_id', $this->a101->id));
});
