<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Actions\RegisterRefund;
use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Refund;
use App\Modules\Billing\Support\LedgerBalance;
use App\Modules\Billing\Support\PaymentReceipt;
use App\Modules\Billing\Support\UnitCredit;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * G4 (BIL-10): reintegros. Devuelven parte de lo que un abono dejó a favor, con su débito en el
 * libro, sin superar ese saldo; lo devuelto ya no cubre cargos que lleguen después.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->a101, $this->a102] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101', 'aliquot' => '50']),
        Unit::factory()->create(['code' => 'A-102', 'aliquot' => '50']),
    ]);
    $this->expen = ($this->inCondo)(fn () => Account::query()->where('code', 'EXPEN')->sole());

    $this->charge = fn (string $month, int $amount, ?Unit $unit = null) => ($this->inCondo)(
        fn () => app(CreateCharge::class)->handle($this->expen, [
            'unit_id' => ($unit ?? $this->a101)->id, 'concept' => 'Expensas '.$month, 'amount' => $amount,
            'period' => CarbonImmutable::parse($month.'-01'), 'due_date' => CarbonImmutable::parse($month.'-10'),
        ]),
    );
    $this->pay = fn (int $amount, ?Unit $unit = null, string $paidOn = '2026-12-10') => ($this->inCondo)(
        fn () => app(RegisterPayment::class)->handle([
            'unit_id' => ($unit ?? $this->a101)->id, 'method' => PaymentMethod::Transfer, 'amount' => $amount,
            'paid_on' => CarbonImmutable::parse($paidOn),
        ]),
    );
    $this->refund = fn (Payment $payment, int $amount, string $on = '2026-12-16', string $reason = 'Pagó de más') => ($this->inCondo)(
        fn () => app(RegisterRefund::class)->handle($payment, [
            'method' => PaymentMethod::Cash, 'amount' => $amount, 'refunded_on' => CarbonImmutable::parse($on), 'reason' => $reason,
        ]),
    );
    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create(['name' => 'Carmen Contadora']);
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };

    // A-101 debe 300 y paga 500: le quedan 200 a favor.
    ($this->charge)('2026-11', 30_000);
    $this->payment = ($this->pay)(50_000);
});

it('registra un reintegro del saldo a favor con su débito en EXPEN', function () {
    ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/abonos/'.$this->payment->id.'/reintegros', [
        'method' => 'transfer', 'amount' => '150,00', 'refunded_on' => '2026-12-15', 'reason' => ' Pagó de más ', 'reference' => 'DEV-1',
    ])->assertRedirect('/condominio/cobranza/abonos/'.$this->payment->id)->assertSessionHasNoErrors();

    $refund = ($this->inCondo)(fn () => Refund::query()->sole());
    expect($refund->amount)->toBe(15_000)
        ->and($refund->unit_id)->toBe($this->a101->id)
        ->and($refund->reason)->toBe('Pagó de más')
        ->and($refund->reference)->toBe('DEV-1')
        ->and($refund->recorder?->name)->toBe('Carmen Contadora');

    $entry = ($this->inCondo)(fn () => $refund->ledgerEntries()->with('account')->sole());
    expect($entry->direction->value)->toBe('debit')
        ->and($entry->account->code)->toBe('EXPEN')
        ->and($entry->amount)->toBe(15_000)
        ->and($entry->description)->toBe('Reintegro: Pagó de más')
        ->and($entry->occurred_at->equalTo(CarbonImmutable::parse('2026-12-15', 'America/La_Paz')))->toBeTrue();

    // La vivienda tenía -200 (a favor) en el libro y ahora -50; le quedan 50 a favor.
    expect(($this->inCondo)(fn () => LedgerBalance::forUnit($this->a101->id)))->toBe(-5_000)
        ->and(($this->inCondo)(fn () => UnitCredit::forUnit($this->a101->id)))->toBe(5_000)
        ->and(($this->inCondo)(fn () => $this->payment->fresh()?->unallocated()))->toBe(5_000);
});

it('no puede superar lo que el abono tiene a favor', function () {
    $accountant = ($this->as)(CondominiumRole::Accountant);
    $url = '/condominio/cobranza/abonos/'.$this->payment->id.'/reintegros';
    $data = ['method' => 'cash', 'refunded_on' => '2026-12-16', 'reason' => 'Pagó de más'];

    // Pagó 500 pero 300 cubrieron un cargo: se puede devolver hasta 200.
    $accountant->post($url, [...$data, 'amount' => '200.01'])
        ->assertSessionHasErrors(['amount' => 'Se puede reintegrar hasta Bs. 200,00, lo que el abono tiene a favor.']);
    $accountant->post($url, [...$data, 'amount' => '120'])->assertSessionHasNoErrors();
    $accountant->post($url, [...$data, 'amount' => '80.01'])->assertSessionHasErrors('amount');
    $accountant->post($url, [...$data, 'amount' => '80'])->assertSessionHasNoErrors();
    $accountant->post($url, [...$data, 'amount' => '1'])
        ->assertSessionHasErrors(['amount' => 'Este abono ya no tiene saldo a favor para reintegrar.']);

    expect((int) ($this->inCondo)(fn () => Refund::query()->sum('amount')))->toBe(20_000)
        ->and(($this->inCondo)(fn () => UnitCredit::forUnit($this->a101->id)))->toBe(0);
});

it('lo reintegrado ya no cubre los cargos que llegan después', function () {
    ($this->refund)($this->payment, 15_000);

    $december = ($this->charge)('2026-12', 30_000);

    // Del saldo a favor de 200 se devolvieron 150: el cargo nuevo solo recibe 50.
    expect($december->paid_amount)->toBe(5_000)
        ->and($december->status)->toBe(ChargeStatus::Partial)
        ->and(($this->inCondo)(fn () => UnitCredit::forUnit($this->a101->id)))->toBe(0);
});

it('un saldo ya aplicado a un cargo no se puede reintegrar', function () {
    ($this->charge)('2026-12', 30_000);

    expect(fn () => ($this->refund)($this->payment, 1))
        ->toThrow(ValidationException::class, 'Este abono ya no tiene saldo a favor para reintegrar.');
});

it('valida el reintegro', function (array $overrides, string $field) {
    ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/abonos/'.$this->payment->id.'/reintegros', [
        'method' => 'cash', 'amount' => '50', 'refunded_on' => '2026-12-16', 'reason' => 'Pagó de más', ...$overrides,
    ])->assertSessionHasErrors($field);

    expect(($this->inCondo)(fn () => Refund::query()->count()))->toBe(0);
})->with([
    'sin motivo' => [['reason' => '  '], 'reason'],
    'motivo largo' => [['reason' => str_repeat('x', 256)], 'reason'],
    'monto cero' => [['amount' => '0'], 'amount'],
    'monto con letras' => [['amount' => 'cincuenta'], 'amount'],
    'forma desconocida' => [['method' => 'cheque'], 'method'],
    'fecha futura' => [['refunded_on' => '2026-12-17'], 'refunded_on'],
    'antes del abono' => [['refunded_on' => '2026-12-09'], 'refunded_on'],
]);

it('dos reintegros a la vez no devuelven más que el saldo', function () {
    // El candado de la vivienda serializa: el segundo ve el saldo que dejó el primero.
    ($this->refund)($this->payment, 15_000);

    expect(fn () => ($this->refund)($this->payment, 10_000))->toThrow(ValidationException::class)
        ->and(($this->inCondo)(fn () => Refund::query()->count()))->toBe(1);
});

it('el detalle del abono muestra lo reintegrado y deja reintegrar el resto', function () {
    ($this->refund)($this->payment, 5_000, reason: 'Devolución parcial');

    ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/abonos/'.$this->payment->id)->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('payment.allocated', 30_000)
            ->where('payment.refunded', 5_000)
            ->where('payment.unallocated', 15_000)
            ->has('refunds', 1)
            ->where('refunds.0.reason', 'Devolución parcial')
            ->where('refunds.0.method_label', 'Efectivo')
            ->where('can.refund', true)
            ->where('today', '2026-12-16')
            // Los asientos del abono y el del reintegro.
            ->where('entries', fn ($entries) => collect($entries)->pluck('description')->contains('Reintegro: Devolución parcial')));

    ($this->as)(CondominiumRole::Board)->get('/condominio/cobranza/abonos/'.$this->payment->id)
        ->assertInertia(fn (Assert $page) => $page->where('can.refund', false));
});

it('la lista de abonos descuenta lo reintegrado de lo que queda a favor', function () {
    ($this->refund)($this->payment, 5_000);

    ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/abonos')
        ->assertInertia(fn (Assert $page) => $page
            ->where('payments.data.0.refunded', 5_000)
            ->where('payments.data.0.unallocated', 15_000));
});

it('lista los reintegros con su abono, del más nuevo al más viejo', function () {
    ($this->refund)($this->payment, 5_000, '2026-12-11', 'Primero');
    $other = ($this->pay)(10_000, $this->a102);
    ($this->refund)($other, 10_000, '2026-12-15', 'Abono duplicado');

    $accountant = ($this->as)(CondominiumRole::Accountant);
    $accountant->get('/condominio/cobranza/abonos/reintegros')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('condominium/billing/refunds/index')
        ->has('refunds.data', 2)
        ->where('refunds.data.0.unit', 'A-102')
        ->where('refunds.data.0.reason', 'Abono duplicado')
        ->where('refunds.data.0.payment_id', $other->id)
        ->where('refunds.data.0.receipt_number', $other->receiptLabel())
        ->where('refunds.data.1.reason', 'Primero')
        ->has('pending_requests'));

    $accountant->get('/condominio/cobranza/abonos/reintegros?q=duplicado')
        ->assertInertia(fn (Assert $page) => $page->has('refunds.data', 1));
});

it('el recibo muestra el reintegro y lo que sigue a favor', function () {
    ($this->refund)($this->payment, 15_000, reason: 'Pagó de más');

    $data = ($this->inCondo)(fn () => PaymentReceipt::data($this->payment->fresh()));

    expect($data['refunds'])->toBe([['date' => '16/12/2026', 'reason' => 'Pagó de más', 'amount' => 'Bs. 150,00']])
        ->and($data['credit'])->toBe('Bs. 50,00')
        ->and($data['amount'])->toBe('Bs. 500,00');
});

it('directorio ve los reintegros sin registrarlos; guardia no entra', function () {
    $url = '/condominio/cobranza/abonos/'.$this->payment->id.'/reintegros';
    $data = ['method' => 'cash', 'amount' => '50', 'refunded_on' => '2026-12-16', 'reason' => 'x'];

    $board = ($this->as)(CondominiumRole::Board);
    $board->get('/condominio/cobranza/abonos/reintegros')->assertOk();
    $board->post($url, $data)->assertForbidden();

    $guard = ($this->as)(CondominiumRole::Guard);
    $guard->get('/condominio/cobranza/abonos/reintegros')->assertForbidden();
    $guard->post($url, $data)->assertForbidden();

    expect(($this->inCondo)(fn () => Refund::query()->count()))->toBe(0);
});

it('no muestra ni reintegra abonos de otro condominio', function () {
    ($this->refund)($this->payment, 5_000);
    $other = Condominium::factory()->create();
    $user = User::factory()->create();
    app(AddMember::class)->handle($other, $user, CondominiumRole::Admin);
    $outsider = $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $other->id]);

    $outsider->post('/condominio/cobranza/abonos/'.$this->payment->id.'/reintegros', [
        'method' => 'cash', 'amount' => '50', 'refunded_on' => '2026-12-16', 'reason' => 'x',
    ])->assertNotFound();
    $outsider->get('/condominio/cobranza/abonos/reintegros')->assertInertia(fn (Assert $page) => $page->has('refunds.data', 0));
});

it('la base exige monto positivo, motivo, forma conocida y la vivienda del abono', function (Closure $values, string $error) {
    $refund = ($this->refund)($this->payment, 5_000);

    expect(fn () => DB::table('refunds')->where('id', $refund->id)->update($values($this)))
        ->toThrow(QueryException::class, $error);
})->with([
    'monto cero' => [fn () => ['amount' => 0], 'refunds_amount_check'],
    'sin motivo' => [fn () => ['reason' => '  '], 'refunds_reason_check'],
    'forma desconocida' => [fn () => ['method' => 'cheque'], 'refunds_method_check'],
    'otra vivienda' => [fn ($test) => ['unit_id' => $test->a102->id], 'foreign key'],
]);

it('rechaza un reintegro de monto no positivo desde código', function () {
    expect(fn () => ($this->refund)($this->payment, 0))->toThrow(InvalidArgumentException::class);
});

it('el libro y el saldo a favor cuadran después de abonos, cargos y reintegros', function () {
    ($this->refund)($this->payment, 10_000);
    ($this->charge)('2026-12', 4_000);
    $second = ($this->pay)(20_000);
    ($this->refund)($second, 20_000);

    $charges = (int) ($this->inCondo)(fn () => Charge::query()->where('unit_id', $this->a101->id)->sum(DB::raw('amount - paid_amount')));
    expect(($this->inCondo)(fn () => LedgerBalance::forUnit($this->a101->id)))
        ->toBe($charges - ($this->inCondo)(fn () => UnitCredit::forUnit($this->a101->id)))
        ->and(($this->inCondo)(fn () => LedgerEntry::query()->where('source_type', 'refund')->count()))->toBe(2);
});
