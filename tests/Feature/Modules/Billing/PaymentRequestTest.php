<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\ApprovePaymentRequest;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RejectPaymentRequest;
use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Enums\PaymentRequestStatus;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentRequest;
use App\Modules\Billing\Notifications\PaymentRequestReviewed;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Enums\UnitType;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * G3 (BIL-08): el residente avisa que pagó, con el comprobante; la administración aprueba (se crea el
 * abono con su recibo) o rechaza con un motivo, y el residente recibe un correo.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    Storage::fake('local');
    Notification::fake();
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['name' => 'Torres del Sol', 'timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->a101, $this->a102, $this->pool] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101', 'aliquot' => '50']),
        Unit::factory()->create(['code' => 'A-102', 'aliquot' => '50']),
        Unit::factory()->create(['code' => 'PISCINA', 'type' => UnitType::Common]),
    ]);
    $this->expen = ($this->inCondo)(fn () => Account::query()->where('code', 'EXPEN')->sole());

    $this->rosa = User::factory()->create(['name' => 'Rosa Quispe', 'email' => 'rosa@demo.test']);
    ($this->inCondo)(fn () => app(AddResident::class)->handle($this->a101, [
        'name' => 'Rosa Quispe', 'email' => 'rosa@demo.test', 'relation' => 'owner', 'is_primary' => true, 'is_billing_contact' => true,
    ]));

    $this->charge = fn (string $month, int $amount, ?Unit $unit = null) => ($this->inCondo)(
        fn () => app(CreateCharge::class)->handle($this->expen, [
            'unit_id' => ($unit ?? $this->a101)->id, 'concept' => 'Expensas '.$month, 'amount' => $amount,
            'period' => CarbonImmutable::parse($month.'-01'), 'due_date' => CarbonImmutable::parse($month.'-10'),
        ]),
    );
    $this->login = fn (User $user) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create(['name' => 'Carmen Contadora']);
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return ($this->login)($user);
    };
    $this->submit = fn (array $overrides = []) => ($this->login)($this->rosa)->post('/condominio/cobranza/mis-pagos', [
        'unit_id' => $this->a101->id, 'method' => 'transfer', 'amount' => '500,00', 'paid_on' => '2026-12-15',
        'reference' => ' TRX-77 ', 'notes' => 'Expensas de diciembre',
        'receipt' => UploadedFile::fake()->image('transferencia.jpg'),
        ...$overrides,
    ]);
    $this->request = fn () => ($this->inCondo)(fn () => PaymentRequest::query()->latest('id')->firstOrFail());
});

it('el residente avisa un pago con comprobante y queda pendiente', function () {
    ($this->submit)()->assertRedirect('/condominio/cobranza/mis-pagos')->assertSessionHasNoErrors();

    $request = ($this->request)();
    expect($request->status)->toBe(PaymentRequestStatus::Pending)
        ->and($request->unit_id)->toBe($this->a101->id)
        ->and($request->submitted_by)->toBe($this->rosa->id)
        ->and($request->amount)->toBe(50_000)
        ->and($request->paid_on->toDateString())->toBe('2026-12-15')
        ->and($request->reference)->toBe('TRX-77')
        ->and($request->receipt_name)->toBe('transferencia.jpg')
        ->and($request->receipt_path)->toStartWith('payment-requests/'.$this->condominium->id.'/');
    Storage::disk('local')->assertExists($request->receipt_path);
    expect(($this->inCondo)(fn () => Payment::query()->count()))->toBe(0);
});

it('"Mis pagos" muestra la cuenta del condominio, sus unidades y lo que avisó', function () {
    ($this->inCondo)(fn () => BankAccount::query()->create([
        'bank_name' => 'Banco Unión', 'account_type' => 'Caja de ahorro', 'account_number' => '1000-2000-3',
        'holder_name' => 'Condominio Torres del Sol', 'holder_document' => '1234567',
    ]));
    ($this->submit)();

    ($this->login)($this->rosa)->get('/condominio/cobranza/mis-pagos')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('condominium/billing/my-payments/index')
        ->where('bank_account.bank_name', 'Banco Unión')
        ->where('bank_account.account_number', '1000-2000-3')
        ->where('units', [['value' => $this->a101->id, 'label' => 'A-101 · Vivienda']])
        ->where('methods.0.value', 'transfer')
        ->where('methods.1.value', 'deposit')
        ->has('methods', 2)
        ->where('today', '2026-12-16')
        ->has('requests.data', 1)
        ->where('requests.data.0.unit', 'A-101')
        ->where('requests.data.0.status', 'pending')
        ->where('requests.data.0.receipt_number', null));
});

it('sin cuenta cargada, el residente ve el aviso', function () {
    ($this->login)($this->rosa)->get('/condominio/cobranza/mis-pagos')
        ->assertInertia(fn (Assert $page) => $page->where('bank_account', null));
});

it('valida la solicitud', function (array $overrides, string $field) {
    $codes = ['A-102' => $this->a102->id, 'PISCINA' => $this->pool->id];
    if (isset($overrides['unit_id'])) {
        $overrides['unit_id'] = $codes[$overrides['unit_id']];
    }

    ($this->submit)($overrides)->assertSessionHasErrors($field);

    expect(($this->inCondo)(fn () => PaymentRequest::query()->count()))->toBe(0);
    expect(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'sin comprobante' => [['receipt' => null], 'receipt'],
    'comprobante de otro tipo' => [['receipt' => UploadedFile::fake()->create('a.zip', 10, 'application/zip')], 'receipt'],
    'efectivo' => [['method' => 'cash'], 'method'],
    'monto cero' => [['amount' => '0'], 'amount'],
    'monto con letras' => [['amount' => '50 Bs'], 'amount'],
    'fecha futura' => [['paid_on' => '2026-12-17'], 'paid_on'],
    'unidad de otro' => [['unit_id' => 'A-102'], 'unit_id'],
    'área común' => [['unit_id' => 'PISCINA'], 'unit_id'],
]);

it('solo avisa pagos de sus unidades, y no deja el comprobante suelto', function () {
    ($this->submit)(['unit_id' => $this->a102->id])->assertSessionHasErrors('unit_id');

    expect(($this->inCondo)(fn () => PaymentRequest::query()->count()))->toBe(0);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('un residente que ya se fue no puede avisar pagos', function () {
    ($this->inCondo)(fn () => UnitResident::query()->where('user_id', $this->rosa->id)->update(['until' => '2026-12-15']));

    ($this->login)($this->rosa)->get('/condominio/cobranza/mis-pagos')->assertForbidden();
    ($this->submit)()->assertForbidden();
});

it('el personal sin unidad no entra a "Mis pagos"', function () {
    ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/mis-pagos')->assertForbidden();
});

it('aprobar crea el abono con su recibo, copia el comprobante, cubre cargos y avisa', function () {
    $december = ($this->charge)('2026-12', 30_000);
    $november = ($this->charge)('2026-11', 30_000);
    ($this->submit)();
    $request = ($this->request)();

    ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/abonos/solicitudes/'.$request->id.'/aprobar')
        ->assertRedirect('/condominio/cobranza/abonos/solicitudes/'.$request->id);

    $request = ($this->request)();
    $payment = ($this->inCondo)(fn () => Payment::query()->sole());
    expect($request->status)->toBe(PaymentRequestStatus::Approved)
        ->and($request->payment_id)->toBe($payment->id)
        ->and($request->reviewed_at)->not->toBeNull()
        ->and($request->reviewer?->name)->toBe('Carmen Contadora')
        ->and($payment->receipt_number)->toBe(1)
        ->and($payment->amount)->toBe(50_000)
        ->and($payment->unit_id)->toBe($this->a101->id)
        ->and($payment->method->value)->toBe('transfer')
        ->and($payment->paid_on->toDateString())->toBe('2026-12-15')
        ->and($payment->reference)->toBe('TRX-77')
        ->and($payment->recorded_by)->toBe($request->reviewed_by)
        ->and($payment->receipt_name)->toBe('transferencia.jpg')
        ->and($payment->receipt_path)->not->toBe($request->receipt_path);
    // Cada uno con su archivo: borrar uno no deja al otro sin comprobante.
    Storage::disk('local')->assertExists([$payment->receipt_path, $request->receipt_path]);
    expect(Storage::disk('local')->get($payment->receipt_path))->toBe(Storage::disk('local')->get($request->receipt_path));

    expect(($this->inCondo)(fn () => $november->fresh()->status))->toBe(ChargeStatus::Paid)
        ->and(($this->inCondo)(fn () => $december->fresh()->paid_amount))->toBe(20_000);

    Notification::assertSentTo($this->rosa, PaymentRequestReviewed::class, function (PaymentRequestReviewed $notification) {
        $mail = $notification->toMail($this->rosa);

        return $notification->approved
            && $mail->subject === 'Torres del Sol: pago aprobado'
            && str_contains(implode(' ', $mail->introLines), 'Bs. 500,00')
            && str_contains(implode(' ', $mail->introLines), 'A-101')
            && str_contains(implode(' ', $mail->introLines), 'N.º 000001');
    });
});

it('rechazar pide motivo, no crea abono y avisa con el motivo', function () {
    ($this->submit)();
    $request = ($this->request)();
    $url = '/condominio/cobranza/abonos/solicitudes/'.$request->id.'/rechazar';

    ($this->as)(CondominiumRole::Accountant)->post($url, ['reason' => ''])->assertSessionHasErrors('reason');
    expect(($this->request)()->status)->toBe(PaymentRequestStatus::Pending);
    Notification::assertNothingSent();

    ($this->as)(CondominiumRole::Accountant)->post($url, ['reason' => 'El comprobante no se lee'])
        ->assertRedirect('/condominio/cobranza/abonos/solicitudes/'.$request->id);

    $request = ($this->request)();
    expect($request->status)->toBe(PaymentRequestStatus::Rejected)
        ->and($request->rejection_reason)->toBe('El comprobante no se lee')
        ->and($request->payment_id)->toBeNull()
        ->and(($this->inCondo)(fn () => Payment::query()->count()))->toBe(0);

    Notification::assertSentTo($this->rosa, PaymentRequestReviewed::class, function (PaymentRequestReviewed $notification) {
        $mail = $notification->toMail($this->rosa);

        return ! $notification->approved
            && $mail->subject === 'Torres del Sol: pago rechazado'
            && str_contains(implode(' ', $mail->introLines), 'Motivo: El comprobante no se lee');
    });

    ($this->login)($this->rosa)->get('/condominio/cobranza/mis-pagos')->assertInertia(fn (Assert $page) => $page
        ->where('requests.data.0.status', 'rejected')
        ->where('requests.data.0.rejection_reason', 'El comprobante no se lee'));
});

it('una solicitud revisada no se vuelve a revisar', function () {
    ($this->submit)();
    $request = ($this->request)();
    $accountant = ($this->as)(CondominiumRole::Accountant);
    $accountant->post('/condominio/cobranza/abonos/solicitudes/'.$request->id.'/aprobar');

    $accountant->post('/condominio/cobranza/abonos/solicitudes/'.$request->id.'/aprobar')->assertForbidden();
    $accountant->post('/condominio/cobranza/abonos/solicitudes/'.$request->id.'/rechazar', ['reason' => 'x'])->assertForbidden();

    // Y desde código, aunque la política ya no deje (dos personas a la vez).
    expect(fn () => ($this->inCondo)(fn () => app(ApprovePaymentRequest::class)->handle($request, null)))
        ->toThrow(ValidationException::class, 'La solicitud ya fue revisada.');
    expect(($this->inCondo)(fn () => Payment::query()->count()))->toBe(1);
    Notification::assertSentToTimes($this->rosa, PaymentRequestReviewed::class, 1);
});

it('si el abono no se puede crear, la solicitud sigue pendiente', function () {
    ($this->submit)();
    $request = ($this->request)();
    // La unidad dejó de recibir cargos mientras esperaba revisión.
    ($this->inCondo)(fn () => $this->a101->forceFill(['is_active' => false])->save());

    expect(fn () => ($this->inCondo)(fn () => app(ApprovePaymentRequest::class)->handle($request, null)))
        ->toThrow(ValidationException::class);

    expect(($this->request)()->status)->toBe(PaymentRequestStatus::Pending)
        ->and(($this->inCondo)(fn () => Payment::query()->count()))->toBe(0);
    Notification::assertNothingSent();
});

it('la lista muestra las pendientes por defecto, con el contador', function () {
    ($this->submit)();
    ($this->submit)(['amount' => '100']);
    $rejected = ($this->request)();
    ($this->inCondo)(fn () => app(RejectPaymentRequest::class)->handle($rejected, 'Duplicado', null));

    $accountant = ($this->as)(CondominiumRole::Accountant);
    $accountant->get('/condominio/cobranza/abonos/solicitudes')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('condominium/billing/payment-requests/index')
        ->where('filters.status', 'pending')
        ->where('pending_requests', 1)
        ->has('requests.data', 1)
        ->where('requests.data.0.unit', 'A-101')
        ->where('requests.data.0.submitter', 'Rosa Quispe')
        ->where('requests.data.0.amount', 50_000));

    $accountant->get('/condominio/cobranza/abonos/solicitudes?status=all')
        ->assertInertia(fn (Assert $page) => $page->where('filters.status', 'all')->has('requests.data', 2));
    $accountant->get('/condominio/cobranza/abonos/solicitudes?status=rejected')
        ->assertInertia(fn (Assert $page) => $page->has('requests.data', 1)->where('requests.data.0.status', 'rejected'));

    // El contador también en la lista de abonos.
    $accountant->get('/condominio/cobranza/abonos')->assertInertia(fn (Assert $page) => $page->where('pending_requests', 1));
});

it('el detalle muestra la solicitud, lo que debe la unidad y si se puede revisar', function () {
    ($this->charge)('2026-11', 30_000);
    ($this->submit)();
    $request = ($this->request)();

    ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/abonos/solicitudes/'.$request->id)->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/billing/payment-requests/show')
            ->where('request.unit', 'A-101')
            ->where('request.submitter_email', 'rosa@demo.test')
            ->where('request.receipt_name', 'transferencia.jpg')
            ->where('unit_debt', 30_000)
            ->where('unit_credit', 0)
            ->where('can.review', true));

    ($this->as)(CondominiumRole::Board)->get('/condominio/cobranza/abonos/solicitudes/'.$request->id)
        ->assertInertia(fn (Assert $page) => $page->where('can.review', false));
});

it('los comprobantes y el recibo se bajan con permiso', function () {
    ($this->submit)();
    $request = ($this->request)();

    ($this->as)(CondominiumRole::Board)->get('/condominio/cobranza/abonos/solicitudes/'.$request->id.'/comprobante')
        ->assertOk()->assertDownload('transferencia.jpg');
    ($this->login)($this->rosa)->get('/condominio/cobranza/mis-pagos/'.$request->id.'/comprobante')
        ->assertOk()->assertDownload('transferencia.jpg');
    ($this->login)($this->rosa)->get('/condominio/cobranza/mis-pagos/'.$request->id.'/recibo')->assertNotFound();
    ($this->login)($this->rosa)->get('/condominio/cobranza/abonos/solicitudes/'.$request->id.'/comprobante')->assertForbidden();

    ($this->inCondo)(fn () => app(ApprovePaymentRequest::class)->handle($request, null));
    ($this->login)($this->rosa)->get('/condominio/cobranza/mis-pagos/'.$request->id.'/recibo')
        ->assertOk()->assertHeader('content-type', 'application/pdf');
});

it('un residente no ve lo que avisó otro de la misma unidad', function () {
    ($this->submit)();
    $request = ($this->request)();
    $hugo = User::factory()->create(['email' => 'hugo@demo.test']);
    ($this->inCondo)(fn () => app(AddResident::class)->handle($this->a101, ['name' => 'Hugo', 'email' => 'hugo@demo.test', 'relation' => 'tenant']));

    ($this->login)($hugo)->get('/condominio/cobranza/mis-pagos')->assertInertia(fn (Assert $page) => $page->has('requests.data', 0));
    ($this->login)($hugo)->get('/condominio/cobranza/mis-pagos/'.$request->id.'/comprobante')->assertForbidden();
});

it('directorio ve las solicitudes sin revisarlas; guardia no entra; la cuenta la carga quien maneja la cobranza', function () {
    ($this->submit)();
    $request = ($this->request)();

    $board = ($this->as)(CondominiumRole::Board);
    $board->get('/condominio/cobranza/abonos/solicitudes')->assertOk();
    $board->post('/condominio/cobranza/abonos/solicitudes/'.$request->id.'/aprobar')->assertForbidden();
    $board->get('/condominio/cobranza/abonos/cuenta-bancaria')->assertForbidden();

    $guard = ($this->as)(CondominiumRole::Guard);
    $guard->get('/condominio/cobranza/abonos/solicitudes')->assertForbidden();
    $guard->get('/condominio/cobranza/abonos/solicitudes/'.$request->id)->assertForbidden();

    ($this->login)($this->rosa)->get('/condominio/cobranza/abonos/solicitudes')->assertForbidden();
    ($this->login)($this->rosa)->post('/condominio/cobranza/abonos/solicitudes/'.$request->id.'/aprobar')->assertForbidden();
});

it('guarda la cuenta bancaria del condominio', function () {
    $accountant = ($this->as)(CondominiumRole::Accountant);
    $accountant->get('/condominio/cobranza/abonos/cuenta-bancaria')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('condominium/billing/bank-account/edit')->where('account', null));

    $accountant->put('/condominio/cobranza/abonos/cuenta-bancaria', [
        'bank_name' => ' Banco Unión ', 'account_type' => '', 'account_number' => '1000-2000-3',
        'holder_name' => 'Condominio Torres del Sol', 'holder_document' => '', 'instructions' => 'Poné la unidad en la glosa',
    ])->assertRedirect('/condominio/cobranza/abonos/cuenta-bancaria')->assertSessionHasNoErrors();
    $accountant->put('/condominio/cobranza/abonos/cuenta-bancaria', [
        'bank_name' => 'Banco Unión', 'account_number' => '9999', 'holder_name' => 'Condominio Torres del Sol',
    ])->assertSessionHasNoErrors();

    $account = ($this->inCondo)(fn () => BankAccount::query()->sole());
    expect($account->bank_name)->toBe('Banco Unión')
        ->and($account->account_number)->toBe('9999')
        ->and($account->account_type)->toBeNull()
        ->and($account->instructions)->toBeNull();

    $accountant->put('/condominio/cobranza/abonos/cuenta-bancaria', ['bank_name' => '', 'account_number' => '', 'holder_name' => ''])
        ->assertSessionHasErrors(['bank_name', 'account_number', 'holder_name']);
});

it('no muestra solicitudes ni la cuenta de otro condominio', function () {
    ($this->submit)();
    $request = ($this->request)();
    ($this->inCondo)(fn () => BankAccount::query()->create(['bank_name' => 'Banco Unión', 'account_number' => '1', 'holder_name' => 'Torres']));

    $other = Condominium::factory()->create();
    $user = User::factory()->create();
    app(AddMember::class)->handle($other, $user, CondominiumRole::Admin);
    $outsider = $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $other->id]);

    $outsider->get('/condominio/cobranza/abonos/solicitudes/'.$request->id)->assertNotFound();
    $outsider->post('/condominio/cobranza/abonos/solicitudes/'.$request->id.'/aprobar')->assertNotFound();
    $outsider->get('/condominio/cobranza/abonos/solicitudes?status=all')->assertInertia(fn (Assert $page) => $page->has('requests.data', 0));
    $outsider->get('/condominio/cobranza/abonos/cuenta-bancaria')->assertInertia(fn (Assert $page) => $page->where('account', null));
});

it('la base exige un estado coherente y solo transferencia o depósito', function (array $values, string $check) {
    ($this->submit)();
    $request = ($this->request)();

    expect(fn () => DB::table('payment_requests')->where('id', $request->id)->update($values))
        ->toThrow(QueryException::class, $check);
})->with([
    'aprobada sin abono' => [['status' => 'approved', 'reviewed_at' => '2026-12-16 10:00'], 'payment_requests_status_check'],
    'rechazada sin motivo' => [['status' => 'rejected', 'reviewed_at' => '2026-12-16 10:00'], 'payment_requests_status_check'],
    'pendiente con motivo' => [['rejection_reason' => 'x'], 'payment_requests_status_check'],
    'efectivo' => [['method' => 'cash'], 'payment_requests_method_check'],
    'monto cero' => [['amount' => 0], 'payment_requests_amount_check'],
]);

it('un abono no queda en dos solicitudes', function () {
    ($this->submit)();
    ($this->submit)();
    [$first, $second] = ($this->inCondo)(fn () => PaymentRequest::query()->orderBy('id')->get()->all());
    ($this->inCondo)(fn () => app(ApprovePaymentRequest::class)->handle($first, null));
    $paymentId = ($this->inCondo)(fn () => $first->fresh()?->payment_id);

    expect(fn () => DB::table('payment_requests')->where('id', $second->id)->update([
        'status' => 'approved', 'reviewed_at' => '2026-12-16 10:00', 'payment_id' => $paymentId,
    ]))->toThrow(QueryException::class, 'payment_requests_payment_id_unique');
});
