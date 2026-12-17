<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Support\PaymentReceipt;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Money\Money;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * G2 (BIL-09): número de recibo correlativo por condominio, sin repetir ni saltar, y recibo en PDF.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create([
        'name' => 'Torres del Sur', 'address' => 'Av. Ballivián 123', 'timezone' => 'America/La_Paz',
    ]);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->a101, $this->a102] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101']),
        Unit::factory()->create(['code' => 'A-102']),
    ]);
    $this->expen = ($this->inCondo)(fn () => Account::query()->where('code', 'EXPEN')->sole());

    $this->pay = fn (int $amount, ?Unit $unit = null, ?int $condominiumId = null) => $this->tenant->run(
        $condominiumId ?? $this->condominium->id,
        fn () => app(RegisterPayment::class)->handle([
            'unit_id' => ($unit ?? $this->a101)->id, 'method' => PaymentMethod::Deposit, 'amount' => $amount,
            'paid_on' => CarbonImmutable::parse('2026-12-15'), 'reference' => 'BOL-55',
        ]),
    );

    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create(['name' => 'Carmen Contadora']);
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
});

it('numera los recibos de cada condominio por separado, desde 1', function () {
    $other = Condominium::factory()->create();
    app(EnsureSystemAccounts::class)->handle($other->id);
    $otherUnit = $this->tenant->run($other->id, fn () => Unit::factory()->create());

    $numbers = [
        ($this->pay)(1_000)->receipt_number,
        ($this->pay)(2_000, $this->a102)->receipt_number,
        ($this->pay)(5_000, $otherUnit, $other->id)->receipt_number,
        ($this->pay)(3_000)->receipt_number,
    ];

    expect($numbers)->toBe([1, 2, 1, 3])
        ->and(($this->inCondo)(fn () => Payment::query()->orderBy('id')->get()->map->receiptLabel()->all()))->toBe(['000001', '000002', '000003']);
});

it('un abono que falla no se lleva el número: no quedan saltos', function () {
    ($this->pay)(1_000);
    ($this->inCondo)(fn () => app(CreateCharge::class)->handle($this->expen, [
        'unit_id' => $this->a101->id, 'concept' => 'Expensas', 'amount' => 50_000,
        'period' => CarbonImmutable::parse('2026-12-01'), 'due_date' => CarbonImmutable::parse('2026-12-10'),
    ]));

    // Sin la cuenta de sistema, la asignación falla después de tomar el número.
    DB::table('accounts')->where('id', $this->expen->id)->update(['is_system' => false]);
    expect(fn () => ($this->pay)(2_000))->toThrow(Exception::class);
    DB::table('accounts')->where('id', $this->expen->id)->update(['is_system' => true]);

    expect(($this->pay)(3_000)->receipt_number)->toBe(2)
        ->and(DB::table('receipt_sequences')->where('condominium_id', $this->condominium->id)->value('last_number'))->toBe(2);
});

it('la base no deja dos recibos con el mismo número en un condominio', function () {
    $payment = ($this->pay)(1_000);
    $second = ($this->pay)(2_000);

    expect(fn () => DB::transaction(fn () => DB::table('payments')->where('id', $second->id)->update(['receipt_number' => $payment->receipt_number])))
        ->toThrow(QueryException::class, 'payments_condominium_id_receipt_number_unique');
    expect(fn () => DB::transaction(fn () => DB::table('payments')->where('id', $second->id)->update(['receipt_number' => 0])))
        ->toThrow(QueryException::class, 'payments_receipt_number_check');
});

it('el recibo lleva el número, quién pagó, qué cubrió y lo que queda a favor', function () {
    ($this->inCondo)(fn () => app(AddResident::class)->handle($this->a101, [
        'name' => 'Rosa Quispe', 'email' => 'rosa@demo.test', 'relation' => 'owner', 'is_primary' => true, 'is_billing_contact' => true,
    ]));
    ($this->inCondo)(fn () => app(CreateCharge::class)->handle($this->expen, [
        'unit_id' => $this->a101->id, 'concept' => 'Expensas 12/2026', 'amount' => 836_000,
        'period' => CarbonImmutable::parse('2026-12-01'), 'due_date' => CarbonImmutable::parse('2026-12-10'),
    ]));
    $payment = ($this->pay)(850_050);

    $html = ($this->inCondo)(fn () => view(PaymentReceipt::VIEW, PaymentReceipt::data($payment))->render());

    expect($html)
        ->toContain('Torres del Sur')
        ->toContain('Av. Ballivián 123')
        ->toContain('N.º 000001')
        ->toContain('Rosa Quispe')
        ->toContain('A-101')
        ->toContain('Bs. 8.500,50')
        ->toContain('15/12/2026')
        ->toContain('Depósito')
        ->toContain('BOL-55')
        ->toContain('EXPEN · Expensas 12/2026')
        ->toContain('Bs. 8.360,00')
        // Lo que sobra queda a favor.
        ->toContain('Bs. 140,50')
        ->toContain('no es una factura');
});

it('sin contacto de cobranza, el recibo nombra la unidad', function () {
    $payment = ($this->pay)(1_000, $this->a102);

    $html = ($this->inCondo)(fn () => view(PaymentReceipt::VIEW, PaymentReceipt::data($payment))->render());

    expect($html)->toContain('Unidad A-102')->toContain('todo quedó a favor');
});

it('baja el recibo en PDF', function () {
    $payment = ($this->pay)(1_000);

    $response = ($this->as)(CondominiumRole::Board)->get("/condominio/cobranza/abonos/{$payment->id}/recibo");

    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->headers->get('content-disposition'))->toContain('recibo-000001.pdf')
        ->and(substr((string) $response->getContent(), 0, 5))->toBe('%PDF-');
});

it('el recibo se ve con permiso y solo en su condominio', function () {
    $payment = ($this->pay)(1_000);
    $other = Condominium::factory()->create();
    app(EnsureSystemAccounts::class)->handle($other->id);
    $otherPayment = ($this->pay)(1_000, $this->tenant->run($other->id, fn () => Unit::factory()->create()), $other->id);

    ($this->as)(CondominiumRole::Guard)->get("/condominio/cobranza/abonos/{$payment->id}/recibo")->assertForbidden();
    ($this->as)(CondominiumRole::Admin)->get("/condominio/cobranza/abonos/{$otherPayment->id}/recibo")->assertNotFound();
});

it('el listado va de los últimos registrados y muestra el número', function () {
    ($this->pay)(1_000);
    ($this->pay)(2_000);
    ($this->pay)(3_000);

    ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/abonos')
        ->assertInertia(fn (Assert $page) => $page
            ->where('payments.data.0.receipt_number', '000003')
            ->where('payments.data.2.receipt_number', '000001'));

    ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/abonos/'.($this->inCondo)(fn () => Payment::query()->where('receipt_number', 2)->value('id')))
        ->assertInertia(fn (Assert $page) => $page->where('payment.receipt_number', '000002'));
});

it('formatea montos como el frente', function (int $minor, string $currency, string $expected) {
    expect(Money::format($minor, $currency))->toBe($expected);
})->with([
    [836_000, 'BOB', 'Bs. 8.360,00'],
    [5, 'BOB', 'Bs. 0,05'],
    [123_456_789, 'BOB', 'Bs. 1.234.567,89'],
    [-1_050, 'BOB', 'Bs. -10,50'],
    [100_000, 'USD', 'USD 1.000,00'],
]);
