<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Http\Controllers\SignedDocumentController;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Models\PaymentRequest;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/*
 * I1 (API v1, 04-api-movil §5): estado de cuenta, cargos, abonos con recibo por URL firmada y
 * solicitudes de pago del residente. Solo sus unidades del condominio de X-Condominium-Id.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    Storage::fake('local');
    $this->tenant = app(TenantContext::class);
    [$this->a, $this->b] = Condominium::factory()->count(2)->create(['timezone' => 'America/La_Paz', 'currency' => 'BOB']);
    app(EnsureSystemAccounts::class)->handle($this->a->id);
    app(EnsureSystemAccounts::class)->handle($this->b->id);

    $charge = fn (Unit $unit, string $month, int $amount) => app(CreateCharge::class)->handle(Account::query()->where('code', 'EXPEN')->sole(), [
        'unit_id' => $unit->id, 'concept' => 'Expensas '.$month, 'amount' => $amount,
        'period' => CarbonImmutable::parse($month.'-01'), 'due_date' => CarbonImmutable::parse($month.'-10'),
    ]);
    $pay = fn (Unit $unit, int $amount) => app(RegisterPayment::class)->handle([
        'unit_id' => $unit->id, 'method' => PaymentMethod::Transfer, 'amount' => $amount, 'paid_on' => CarbonImmutable::parse('2026-12-01'),
    ]);

    // Ana vive en A-101 (y en B-1 del otro condominio); Luis en A-102.
    [$this->a101, $this->a102, $this->anaPayment, $this->luisPayment] = $this->tenant->run($this->a->id, function () use ($charge, $pay) {
        $a101 = Unit::factory()->create(['code' => 'A-101']);
        $a102 = Unit::factory()->create(['code' => 'A-102']);
        app(AddResident::class)->handle($a101, ['name' => 'Ana', 'email' => 'ana@demo.test', 'relation' => 'owner', 'is_primary' => true, 'is_billing_contact' => true]);
        app(AddResident::class)->handle($a102, ['name' => 'Luis', 'email' => 'luis@demo.test', 'relation' => 'tenant', 'is_primary' => true]);
        foreach (['2026-10', '2026-11', '2026-12'] as $month) {
            $charge($a101, $month, 30_000);
            $charge($a102, $month, 20_000);
        }
        BankAccount::query()->create(['bank_name' => 'Banco Unión', 'account_type' => 'Caja de ahorro', 'account_number' => '1-234567', 'holder_name' => 'Condominio A']);

        return [$a101, $a102, $pay($a101, 30_000), $pay($a102, 70_000)];
    });
    $this->b1 = $this->tenant->run($this->b->id, function () use ($charge) {
        $unit = Unit::factory()->create(['code' => 'B-1']);
        app(AddResident::class)->handle($unit, ['name' => 'Ana', 'email' => 'ana@demo.test', 'relation' => 'tenant', 'is_primary' => true]);
        $charge($unit, '2026-12', 99_900);

        return $unit;
    });

    $this->token = User::query()->where('email', 'ana@demo.test')->sole()->createToken('iPhone')->plainTextToken;
    $this->api = function (string $method, string $uri, ?Condominium $condominium = null, array $data = []): TestResponse {
        app('auth')->forgetGuards();

        return $this->withToken($this->token)->json($method, '/api/v1/'.$uri, $data, ['X-Condominium-Id' => (string) ($condominium ?? $this->a)->id]);
    };
});

it('da el estado de cuenta de una unidad suya', function () {
    ($this->api)('GET', 'units/'.$this->a101->id.'/statement')->assertOk()
        ->assertJsonPath('data.unit', ['id' => $this->a101->id, 'code' => 'A-101', 'label' => 'Ana'])
        ->assertJsonPath('data.balance', ['amount' => 60_000, 'currency' => 'BOB'])
        ->assertJsonPath('data.debt.amount', 60_000)
        ->assertJsonPath('data.months_overdue', 2)
        ->assertJsonPath('data.status', 'in_arrears')
        ->assertJsonCount(2, 'data.open_charges')
        ->assertJsonPath('data.open_charges.0.period', '2026-11')
        ->assertJsonPath('data.open_charges.0.account.code', 'EXPEN')
        ->assertJsonPath('data.open_charges.0.amount.amount', 30_000)
        ->assertJsonCount(1, 'data.recent_payments')
        ->assertJsonPath('data.recent_payments.0.receipt_number', $this->anaPayment->receiptLabel())
        ->assertJsonPath('data.period.from', '2026-01-01')
        ->assertJsonPath('data.period.closing.amount', 60_000)
        ->assertJsonCount(4, 'data.period.movements');
});

it('no da el estado de cuenta de otra unidad ni la de otro condominio', function (Closure $unit, string $condominium) {
    ($this->api)('GET', 'units/'.$unit($this).'/statement', $this->{$condominium})
        ->assertForbidden()->assertJsonPath('error.code', 'forbidden');
})->with([
    'la del vecino' => [fn ($test) => $test->a102->id, 'a'],
    'la suya del otro condominio, pidiendo en este' => [fn ($test) => $test->b1->id, 'a'],
    'la de este, pidiendo en el otro' => [fn ($test) => $test->a101->id, 'b'],
]);

it('en el otro condominio ve la unidad de allá', function () {
    ($this->api)('GET', 'units/'.$this->b1->id.'/statement', $this->b)->assertOk()
        ->assertJsonPath('data.balance.amount', 99_900);
    ($this->api)('GET', 'charges', $this->b)->assertOk()->assertJsonCount(1, 'data');
});

it('lista sus cargos, con filtros por unidad y estado', function () {
    ($this->api)('GET', 'charges')->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.period', '2026-12')
        ->assertJsonPath('data.2.status', 'paid');
    ($this->api)('GET', 'charges?status=open')->assertOk()->assertJsonCount(2, 'data');
    ($this->api)('GET', 'charges?unit_id='.$this->a101->id.'&limit=1')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('meta.next_cursor', fn ($cursor) => is_string($cursor));
    ($this->api)('GET', 'charges?unit_id='.$this->a102->id)->assertForbidden();
    ($this->api)('GET', 'charges?status=interes')->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
});

it('lista sus abonos y da el recibo por URL firmada', function () {
    ($this->api)('GET', 'payments')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $this->anaPayment->id)
        ->assertJsonPath('data.0.allocated.amount', 30_000);
    ($this->api)('GET', 'payments?unit_id='.$this->a102->id)->assertForbidden();

    $url = ($this->api)('GET', 'payments/'.$this->anaPayment->id.'/receipt')->assertOk()->json('data.url');
    app('auth')->forgetGuards();

    // Se abre en el navegador del teléfono: sin token ni condominio.
    $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get($url.'x')->assertForbidden();
    $this->travel(SignedDocumentController::MINUTES + 1)->minutes();
    $this->get($url)->assertForbidden();
});

it('no da el recibo de un abono ajeno', function () {
    ($this->api)('GET', 'payments/'.$this->luisPayment->id.'/receipt')->assertForbidden();
    ($this->api)('GET', 'payments/'.$this->anaPayment->id.'/receipt', $this->b)->assertNotFound();
});

it('da el PDF del estado de cuenta por URL firmada', function () {
    $url = ($this->api)('GET', 'units/'.$this->a101->id.'/statement/pdf?from=2026-11-01&to=2026-11-30')->assertOk()->json('data.url');
    app('auth')->forgetGuards();

    $response = $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->headers->get('content-disposition'))->toContain('estado-de-cuenta-A-101-2026-11-01-2026-11-30.pdf');

    ($this->api)('GET', 'units/'.$this->a102->id.'/statement/pdf')->assertForbidden();
});

it('informa un pago con comprobante y lo ve en su lista', function () {
    ($this->api)('POST', 'payment-requests', data: [
        'unit_id' => $this->a101->id, 'method' => 'transfer', 'amount' => '600.00', 'paid_on' => '2026-12-15',
        'reference' => 'TRX-77', 'receipt' => UploadedFile::fake()->image('comprobante.jpg'),
    ])->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.amount', ['amount' => 60_000, 'currency' => 'BOB'])
        ->assertJsonPath('data.reference', 'TRX-77');

    ($this->api)('GET', 'payment-requests')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.unit_id', $this->a101->id);
    expect($this->tenant->run($this->a->id, fn () => PaymentRequest::query()->count()))->toBe(1);
});

it('valida la solicitud de pago con el formato de errores de la API', function (array $data, string $field) {
    ($this->api)('POST', 'payment-requests', data: [
        'unit_id' => $this->a101->id, 'method' => 'transfer', 'amount' => '600', 'paid_on' => '2026-12-15',
        'receipt' => UploadedFile::fake()->image('comprobante.jpg'), ...$data,
    ])->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['fields' => [$field]]]);
})->with([
    'sin comprobante' => [['receipt' => null], 'receipt'],
    'monto cero' => [['amount' => '0'], 'amount'],
    'fecha futura' => [['paid_on' => '2026-12-17'], 'paid_on'],
    'en efectivo' => [['method' => 'cash'], 'method'],
    'la unidad del vecino' => [['unit_id' => 0], 'unit_id'],
]);

it('no informa pagos de la unidad del vecino', function () {
    ($this->api)('POST', 'payment-requests', data: [
        'unit_id' => $this->a102->id, 'method' => 'transfer', 'amount' => '600', 'paid_on' => '2026-12-15',
        'receipt' => UploadedFile::fake()->image('comprobante.jpg'),
    ])->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['unit_id']]]);
});

it('da la cuenta del condominio para pagar', function () {
    ($this->api)('GET', 'bank-account')->assertOk()
        ->assertJsonPath('data.bank_name', 'Banco Unión')
        ->assertJsonPath('data.account_number', '1-234567');
    ($this->api)('GET', 'bank-account', $this->b)->assertOk()->assertJsonPath('data', null);
});

it('sin token no entra', function () {
    $this->getJson('/api/v1/charges', ['X-Condominium-Id' => (string) $this->a->id])->assertUnauthorized();
});
