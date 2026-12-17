<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\GenerateCharges;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Actions\SaveAccountRate;
use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Enums\RateMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentAllocation;
use App\Modules\Billing\Support\LedgerBalance;
use App\Modules\Billing\Support\UnitCredit;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Enums\UnitType;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * G1 (BIL-07): abonos asignados al cargo más antiguo; lo que sobra queda a favor y cubre los cargos
 * que llegan después.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    Storage::fake('local');
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->a101, $this->a102, $this->pool] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101', 'aliquot' => '50']),
        Unit::factory()->create(['code' => 'A-102', 'aliquot' => '50']),
        Unit::factory()->create(['code' => 'PISCINA', 'type' => UnitType::Common]),
    ]);
    [$this->expen, $this->water] = ($this->inCondo)(fn () => [
        Account::query()->where('code', 'EXPEN')->sole(),
        Account::factory()->create(['code' => 'AGUA', 'name' => 'Consumo de agua']),
    ]);

    $this->charge = fn (Account $account, string $month, int $amount, ?Unit $unit = null, string $concept = 'Cargo') => ($this->inCondo)(
        fn () => app(CreateCharge::class)->handle($account, [
            'unit_id' => ($unit ?? $this->a101)->id, 'concept' => $concept, 'amount' => $amount,
            'period' => CarbonImmutable::parse($month.'-01'), 'due_date' => CarbonImmutable::parse($month.'-10'),
        ]),
    );
    $this->pay = fn (int $amount, ?Unit $unit = null, string $paidOn = '2026-12-16') => ($this->inCondo)(
        fn () => app(RegisterPayment::class)->handle([
            'unit_id' => ($unit ?? $this->a101)->id, 'method' => PaymentMethod::Transfer, 'amount' => $amount,
            'paid_on' => CarbonImmutable::parse($paidOn),
        ]),
    );
    $this->fresh = fn (Charge $charge) => ($this->inCondo)(fn () => $charge->fresh());
    $this->entries = fn (Payment $payment) => ($this->inCondo)(fn () => $payment->ledgerEntries()->with('account')->orderBy('id')->get()
        ->map(fn (LedgerEntry $entry) => $entry->direction->value.' '.$entry->account->code.' '.$entry->amount)->all());

    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create(['name' => 'Carmen Contadora']);
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
});

it('registra un abono con comprobante y lo asigna al cargo más antiguo', function () {
    $december = ($this->charge)($this->expen, '2026-12', 50_000, concept: 'Expensas 12/2026');
    $october = ($this->charge)($this->expen, '2026-10', 40_000, concept: 'Expensas 10/2026');
    $november = ($this->charge)($this->water, '2026-11', 8_000, concept: 'Agua 11/2026');

    $response = ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/abonos', [
        'unit_id' => $this->a101->id, 'method' => 'transfer', 'amount' => '600,00',
        'paid_on' => '2026-12-15', 'reference' => ' TRX-123 ', 'notes' => '',
        'receipt' => UploadedFile::fake()->create('comprobante.pdf', 200, 'application/pdf'),
    ]);

    $payment = ($this->inCondo)(fn () => Payment::query()->sole());
    $response->assertRedirect("/condominio/cobranza/abonos/{$payment->id}");

    expect($payment->amount)->toBe(60_000)
        ->and($payment->method)->toBe(PaymentMethod::Transfer)
        ->and($payment->paid_on->toDateString())->toBe('2026-12-15')
        ->and($payment->reference)->toBe('TRX-123')
        ->and($payment->notes)->toBeNull()
        ->and($payment->receipt_name)->toBe('comprobante.pdf')
        ->and($payment->recorded_by)->not->toBeNull();
    Storage::disk('local')->assertExists((string) $payment->receipt_path);
    expect($payment->receipt_path)->toStartWith("payments/{$this->condominium->id}/");

    // Octubre completo, noviembre (agua) completo y lo que queda a diciembre.
    expect(($this->fresh)($october))->status->toBe(ChargeStatus::Paid)->paid_amount->toBe(40_000)
        ->and(($this->fresh)($november))->status->toBe(ChargeStatus::Paid)->paid_amount->toBe(8_000)
        ->and(($this->fresh)($december))->status->toBe(ChargeStatus::Partial)->paid_amount->toBe(12_000);

    // Un crédito por cargo, en la cuenta de cada uno.
    expect(($this->entries)($payment))->toBe(['credit EXPEN 40000', 'credit AGUA 8000', 'credit EXPEN 12000'])
        ->and(($this->inCondo)(fn () => LedgerBalance::forUnit($this->a101->id)))->toBe(38_000);

    // Queda auditado.
    expect(DB::table('activity_log')->where('subject_type', $payment->getMorphClass())->where('subject_id', $payment->id)->value('event'))->toBe('created');
});

it('lo que sobra queda a favor, asentado en EXPEN', function () {
    $charge = ($this->charge)($this->water, '2026-12', 8_000);

    $payment = ($this->pay)(10_000);

    expect(($this->fresh)($charge)->status)->toBe(ChargeStatus::Paid)
        ->and(($this->inCondo)(fn () => $payment->unallocated()))->toBe(2_000)
        ->and(($this->inCondo)(fn () => UnitCredit::forUnit($this->a101->id)))->toBe(2_000)
        ->and(($this->entries)($payment))->toBe(['credit AGUA 8000', 'credit EXPEN 2000'])
        ->and(($this->inCondo)(fn () => LedgerBalance::forUnit($this->a101->id)))->toBe(-2_000);
});

it('un abono sin cargos abiertos queda entero a favor', function () {
    $payment = ($this->pay)(15_000);

    expect(($this->inCondo)(fn () => $payment->allocations()->count()))->toBe(0)
        ->and(($this->entries)($payment))->toBe(['credit EXPEN 15000']);
});

it('el saldo a favor cubre los cargos que llegan después, y pasa a la cuenta del cargo', function () {
    $payment = ($this->pay)(60_000);

    // Un cargo de AGUA: el saldo se pasa de EXPEN a AGUA.
    $water = ($this->charge)($this->water, '2026-12', 8_000);
    expect(($this->fresh)($water))->status->toBe(ChargeStatus::Paid)->paid_amount->toBe(8_000)
        ->and(($this->entries)($payment))->toBe(['credit EXPEN 60000', 'debit EXPEN 8000', 'credit AGUA 8000']);

    // La generación de EXPEN: ya está en EXPEN, no hacen falta asientos nuevos.
    ($this->inCondo)(fn () => app(SaveAccountRate::class)->handle($this->expen, [
        'effective_from' => CarbonImmutable::parse('2026-01-01'), 'method' => RateMethod::Fixed,
        'amount' => 50_000, 'amounts_by_type' => null, 'overrides' => [],
    ]));
    ($this->inCondo)(fn () => app(GenerateCharges::class)->handle($this->expen, CarbonImmutable::parse('2026-12-01')));

    $generated = ($this->inCondo)(fn () => Charge::query()->where('unit_id', $this->a101->id)->where('account_id', $this->expen->id)->sole());
    expect($generated)->status->toBe(ChargeStatus::Paid)->paid_amount->toBe(50_000)
        ->and(($this->entries)($payment))->toHaveCount(3)
        ->and(($this->inCondo)(fn () => UnitCredit::forUnit($this->a101->id)))->toBe(2_000);

    // La otra unidad no tenía saldo: su cargo queda pendiente.
    expect(($this->inCondo)(fn () => Charge::query()->where('unit_id', $this->a102->id)->sole()->status))->toBe(ChargeStatus::Pending);

    // El libro cuadra: cargos menos abonos.
    expect(($this->inCondo)(fn () => LedgerBalance::forUnit($this->a101->id)))->toBe(58_000 - 60_000)
        ->and(($this->inCondo)(fn () => LedgerBalance::forUnit($this->a101->id, $this->water->id)))->toBe(0)
        ->and(($this->inCondo)(fn () => LedgerBalance::forUnit($this->a101->id, $this->expen->id)))->toBe(-2_000);
});

it('dos abonos con saldo a favor se usan del más viejo al más nuevo', function () {
    $older = ($this->pay)(3_000, paidOn: '2026-12-01');
    $newer = ($this->pay)(5_000, paidOn: '2026-12-10');

    $charge = ($this->charge)($this->expen, '2026-12', 6_000);

    expect(($this->inCondo)(fn () => PaymentAllocation::query()->orderBy('id')->get()->map(fn ($a) => [$a->payment_id, $a->amount])->all()))
        ->toBe([[$older->id, 3_000], [$newer->id, 3_000]])
        ->and(($this->fresh)($charge)->status)->toBe(ChargeStatus::Paid)
        ->and(($this->inCondo)(fn () => UnitCredit::forUnit($this->a101->id)))->toBe(2_000);
});

it('lo cobrado de cada cargo es la suma de sus asignaciones', function () {
    $charges = [
        ($this->charge)($this->expen, '2026-10', 30_000),
        ($this->charge)($this->expen, '2026-11', 30_000),
        ($this->charge)($this->water, '2026-12', 7_777),
    ];
    ($this->pay)(10_000);
    ($this->pay)(25_000);
    ($this->pay)(40_000);

    foreach ($charges as $charge) {
        $fresh = ($this->fresh)($charge);
        expect($fresh->paid_amount)->toBe(($this->inCondo)(fn () => (int) PaymentAllocation::query()->where('charge_id', $charge->id)->sum('amount')));
    }

    // 67.777 de cargos, 75.000 abonados: 7.223 a favor.
    expect(($this->inCondo)(fn () => UnitCredit::forUnit($this->a101->id)))->toBe(7_223)
        ->and(($this->inCondo)(fn () => LedgerBalance::forUnit($this->a101->id)))->toBe(-7_223);
});

it('valida el abono', function (array $overrides, string $field) {
    ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/abonos', [
        'unit_id' => $this->a101->id, 'method' => 'cash', 'amount' => '100', 'paid_on' => '2026-12-16', ...$overrides,
    ])->assertSessionHasErrors($field);

    expect(($this->inCondo)(fn () => Payment::query()->count()))->toBe(0);
})->with([
    'sin monto' => [['amount' => ''], 'amount'],
    'monto cero' => [['amount' => '0,00'], 'amount'],
    'monto con letras' => [['amount' => '10a'], 'amount'],
    'fecha futura' => [['paid_on' => '2026-12-17'], 'paid_on'],
    'forma desconocida' => [['method' => 'cheque'], 'method'],
    'comprobante que no es foto ni PDF' => [['receipt' => UploadedFile::fake()->create('virus.exe', 10)], 'receipt'],
    'comprobante muy grande' => [['receipt' => UploadedFile::fake()->create('grande.pdf', 6_000, 'application/pdf')], 'receipt'],
]);

it('no registra abonos de unidades que no reciben cargos, y no deja el comprobante suelto', function () {
    $as = ($this->as)(CondominiumRole::Accountant);

    $as->post('/condominio/cobranza/abonos', [
        'unit_id' => $this->pool->id, 'method' => 'cash', 'amount' => '100', 'paid_on' => '2026-12-16',
        'receipt' => UploadedFile::fake()->image('foto.jpg'), 'receipt_name' => 'foto.jpg',
    ])->assertSessionHasErrors('unit_id');

    expect(($this->inCondo)(fn () => Payment::query()->count()))->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('el comprobante se borra si el abono no llega a guardarse', function () {
    ($this->charge)($this->expen, '2026-12', 50_000);
    // Sin la cuenta de sistema, la asignación falla dentro de la transacción.
    DB::table('accounts')->where('id', $this->expen->id)->update(['is_system' => false]);

    expect(fn () => ($this->inCondo)(fn () => app(RegisterPayment::class)->handle([
        'unit_id' => $this->a101->id, 'method' => PaymentMethod::Cash, 'amount' => 1_000,
        'paid_on' => CarbonImmutable::parse('2026-12-16'), 'receipt' => UploadedFile::fake()->image('foto.jpg'), 'receipt_name' => 'foto.jpg',
    ])))->toThrow(Exception::class);

    expect(($this->inCondo)(fn () => Payment::query()->count()))->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('la pantalla de registro muestra los cargos abiertos en el orden en que se cubren', function () {
    ($this->charge)($this->expen, '2026-12', 50_000, concept: 'Diciembre');
    ($this->charge)($this->water, '2026-10', 8_000, concept: 'Octubre');
    ($this->charge)($this->expen, '2026-12', 9_000, $this->a102);
    $as = ($this->as)(CondominiumRole::Accountant);

    $as->get('/condominio/cobranza/abonos/registrar')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/billing/payments/create')
            ->where('unit_id', null)
            ->where('open_charges', [])
            ->where('today', '2026-12-16')
            ->has('units', 2));

    $as->get("/condominio/cobranza/abonos/registrar?unidad={$this->a101->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('unit_id', $this->a101->id)
            ->where('open_charges.0.concept', 'Octubre')
            ->where('open_charges.1.concept', 'Diciembre')
            ->where('open_charges.1.balance', 50_000)
            ->has('open_charges', 2)
            ->where('credit', 0));

    // Una unidad que no recibe cargos se ignora.
    $as->get("/condominio/cobranza/abonos/registrar?unidad={$this->pool->id}")
        ->assertInertia(fn (Assert $page) => $page->where('unit_id', null));
});

it('el detalle muestra qué cargos cubrió, lo que queda a favor y sus asientos', function () {
    $charge = ($this->charge)($this->expen, '2026-12', 50_000, concept: 'Expensas 12/2026');
    $payment = ($this->pay)(60_000);

    ($this->as)(CondominiumRole::Board)->get("/condominio/cobranza/abonos/{$payment->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/billing/payments/show')
            ->where('payment.unit', 'A-101')
            ->where('payment.amount', 60_000)
            ->where('payment.allocated', 50_000)
            ->where('payment.unallocated', 10_000)
            ->where('payment.method_label', 'Transferencia')
            ->where('payment.has_receipt', false)
            ->has('allocations', 1)
            ->where('allocations.0.charge_id', $charge->id)
            ->where('allocations.0.concept', 'Expensas 12/2026')
            ->where('allocations.0.charge_status', 'paid')
            ->where('unit_credit', 10_000)
            ->has('entries', 2));

    // Y el cargo muestra el abono.
    ($this->as)(CondominiumRole::Board)->get("/condominio/cobranza/cargos/{$charge->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('charge.paid_amount', 50_000)
            ->has('payments', 1)
            ->where('payments.0.payment_id', $payment->id));
});

it('lista los abonos con filtros', function () {
    ($this->pay)(1_000);
    ($this->pay)(2_000, $this->a102);
    ($this->inCondo)(fn () => app(RegisterPayment::class)->handle([
        'unit_id' => $this->a102->id, 'method' => PaymentMethod::Cash, 'amount' => 3_000,
        'paid_on' => CarbonImmutable::parse('2026-12-01'), 'reference' => 'Boleta 77',
    ]));
    $as = ($this->as)(CondominiumRole::Accountant);
    $rows = fn (string $query) => $as->get('/condominio/cobranza/abonos?'.$query)->assertOk()->viewData('page')['props']['payments']['data'];

    // G2: de los últimos registrados a los primeros.
    expect(array_column($rows(''), 'amount'))->toBe([3_000, 2_000, 1_000])
        ->and(array_column($rows('sort=paid_on&direction=desc'), 'amount'))->toBe([2_000, 1_000, 3_000])
        ->and(array_column($rows("unit={$this->a102->id}"), 'amount'))->toBe([3_000, 2_000])
        ->and(array_column($rows('method=cash'), 'amount'))->toBe([3_000])
        ->and(array_column($rows('q=boleta'), 'unit'))->toBe(['A-102'])
        ->and($rows('')[1]['unallocated'])->toBe(2_000);
});

it('el comprobante se baja con permiso', function () {
    ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/abonos', [
        'unit_id' => $this->a101->id, 'method' => 'deposit', 'amount' => '100', 'paid_on' => '2026-12-16',
        'receipt' => UploadedFile::fake()->image('boleta.jpg'),
    ]);
    $payment = ($this->inCondo)(fn () => Payment::query()->sole());
    $withoutReceipt = ($this->pay)(500);

    ($this->as)(CondominiumRole::Board)->get("/condominio/cobranza/abonos/{$payment->id}/comprobante")
        ->assertOk()
        ->assertDownload('boleta.jpg');
    ($this->as)(CondominiumRole::Board)->get("/condominio/cobranza/abonos/{$withoutReceipt->id}/comprobante")->assertNotFound();
    ($this->as)(CondominiumRole::Guard)->get("/condominio/cobranza/abonos/{$payment->id}/comprobante")->assertForbidden();
});

it('directorio ve los abonos sin registrarlos; guardia y propietario no entran', function (CondominiumRole $role, int $view, int $create) {
    $as = ($this->as)($role);

    $as->get('/condominio/cobranza/abonos')->assertStatus($view);
    $as->get('/condominio/cobranza/abonos/registrar')->assertStatus($create);
    $as->post('/condominio/cobranza/abonos', [
        'unit_id' => $this->a101->id, 'method' => 'cash', 'amount' => '100', 'paid_on' => '2026-12-16',
    ])->assertStatus($create === 200 ? 302 : $create);
})->with([
    'administración' => [CondominiumRole::Admin, 200, 200],
    'contador' => [CondominiumRole::Accountant, 200, 200],
    'directorio' => [CondominiumRole::Board, 200, 403],
    'guardia' => [CondominiumRole::Guard, 403, 403],
    'propietario' => [CondominiumRole::Owner, 403, 403],
]);

it('no muestra abonos ni comprobantes de otro condominio, ni asigna a sus cargos', function () {
    $other = Condominium::factory()->create();
    app(EnsureSystemAccounts::class)->handle($other->id);
    $otherPayment = $this->tenant->run($other->id, fn () => app(RegisterPayment::class)->handle([
        'unit_id' => Unit::factory()->create()->id, 'method' => PaymentMethod::Cash, 'amount' => 1_000,
        'paid_on' => CarbonImmutable::parse('2026-12-16'), 'receipt' => UploadedFile::fake()->image('ajena.jpg'), 'receipt_name' => 'ajena.jpg',
    ]));
    $as = ($this->as)(CondominiumRole::Admin);

    $as->get("/condominio/cobranza/abonos/{$otherPayment->id}")->assertNotFound();
    $as->get("/condominio/cobranza/abonos/{$otherPayment->id}/comprobante")->assertNotFound();
    $as->get('/condominio/cobranza/abonos')->assertInertia(fn (Assert $page) => $page->where('payments.total', 0));

    // Una unidad de otro condominio no se puede abonar desde este.
    $otherUnit = $this->tenant->run($other->id, fn () => Unit::query()->sole());
    $as->post('/condominio/cobranza/abonos', [
        'unit_id' => $otherUnit->id, 'method' => 'cash', 'amount' => '100', 'paid_on' => '2026-12-16',
    ])->assertSessionHasErrors('unit_id');
});

it('rechaza un abono de monto no positivo desde código', function () {
    expect(fn () => ($this->pay)(0))->toThrow(InvalidArgumentException::class);
});

it('la base no deja asignaciones de monto no positivo ni repetidas', function () {
    $charge = ($this->charge)($this->expen, '2026-12', 50_000);
    $payment = ($this->pay)(1_000);

    expect(fn () => DB::transaction(fn () => DB::table('payment_allocations')->insert([
        'condominium_id' => $this->condominium->id, 'payment_id' => $payment->id, 'charge_id' => $charge->id, 'amount' => 0,
    ])))->toThrow(QueryException::class, 'payment_allocations_amount_check');

    expect(fn () => DB::transaction(fn () => DB::table('payment_allocations')->insert([
        'condominium_id' => $this->condominium->id, 'payment_id' => $payment->id, 'charge_id' => $charge->id, 'amount' => 1,
    ])))->toThrow(QueryException::class, 'payment_allocations_payment_id_charge_id_unique');
});

it('valida la unidad desde código', function () {
    expect(fn () => ($this->pay)(1_000, $this->pool))->toThrow(ValidationException::class);
});
