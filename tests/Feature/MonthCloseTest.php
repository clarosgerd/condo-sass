<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Exports\ConsumptionImportDataSheet;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\LateFee;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentRequest;
use App\Modules\Billing\Notifications\ChargesCreated;
use App\Modules\Billing\Notifications\LateFeeReminder;
use App\Modules\Billing\Notifications\PaymentRequestReviewed;
use App\Modules\Billing\Notifications\PaymentRequestSubmitted;
use App\Modules\Billing\Support\ConsumptionImportColumns;
use App\Modules\Billing\Support\LedgerBalance;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;

/*
 * J5: "terminado cuando" de la fase 1A (11-fase-1a-backlog.md): una administradora cierra un mes
 * completo en el sistema y el propietario ve su estado de cuenta.
 *
 * Enero de 2027 en un condominio de dos viviendas, todo por las rutas que usa la gente: tarifas y
 * mora, cargos del mes, consumo de agua, un pago avisado por la propietaria y aprobado, un abono
 * parcial en ventanilla, la corrida de mora y el cierre (resumen, deudas, indicadores,
 * exportación). Al final cada propietario ve su estado de cuenta, en la web y en la app, y todo
 * cuadra con el libro.
 */

/** La planilla de consumos, como la baja la administración desde la plantilla. */
function monthCloseConsumptionFile(array $rows): UploadedFile
{
    $keys = array_keys(ConsumptionImportColumns::COLUMNS);
    $data = array_map(fn (array $row) => array_map(fn (string $key) => $row[$key] ?? null, $keys), $rows);

    return UploadedFile::fake()->createWithContent('consumos.xlsx', Excel::raw(new ConsumptionImportDataSheet($data), ExcelType::XLSX));
}

/** Las props de Inertia de una respuesta. */
function pageProps(TestResponse $response): array
{
    $response->assertOk();

    return $response->viewData('page')['props'];
}

it('una administradora cierra enero y cada propietario ve su estado de cuenta', function () {
    Notification::fake();
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2027-01-02 09:00', 'America/La_Paz'));

    // El condominio y su gente, como los deja la fase 0.
    $tenant = app(TenantContext::class);
    $condominium = Condominium::factory()->create(['name' => 'Edificio Illimani', 'timezone' => 'America/La_Paz']);
    // SP4: cargar consumos es de los planes con servicios.
    $condominium->organization->update(['plan_id' => Plan::query()->where('name', 'Profesional')->value('id')]);
    app(EnsureSystemAccounts::class)->handle($condominium->id);
    $inCondo = fn (Closure $callback) => $tenant->run($condominium->id, $callback);

    [$a101, $a102] = $inCondo(fn () => [
        Unit::factory()->create(['code' => 'A-101', 'aliquot' => '60']),
        Unit::factory()->create(['code' => 'A-102', 'aliquot' => '40']),
    ]);
    $rosa = User::factory()->create(['name' => 'Rosa Quispe', 'email' => 'rosa@ejemplo.bo']);
    $luis = User::factory()->create(['name' => 'Luis Mamani', 'email' => 'luis@ejemplo.bo']);
    $inCondo(function () use ($a101, $a102) {
        app(AddResident::class)->handle($a101, ['name' => 'Rosa Quispe', 'email' => 'rosa@ejemplo.bo', 'relation' => 'owner', 'is_primary' => true, 'is_billing_contact' => true]);
        app(AddResident::class)->handle($a102, ['name' => 'Luis Mamani', 'email' => 'luis@ejemplo.bo', 'relation' => 'owner', 'is_primary' => true, 'is_billing_contact' => true]);
    });
    $carmen = User::factory()->create(['name' => 'Carmen Contadora']);
    app(AddMember::class)->handle($condominium, $carmen, CondominiumRole::Accountant);

    $as = fn (User $user) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $condominium->id]);
    [$expen, $water, $fees] = $inCondo(fn () => [
        Account::query()->where('code', 'EXPEN')->sole(),
        Account::query()->create(['code' => 'AGUA', 'name' => 'Consumo de agua']),
        Account::query()->create(['code' => 'MORA', 'name' => 'Multas por mora']),
    ]);

    // 1. La contadora deja la tarifa de expensas (Bs. 1.000 por alícuota) y la regla de mora.
    $as($carmen)->put("/condominio/cobranza/tarifas/{$expen->id}", ['effective_from' => '2027-01', 'method' => 'aliquot', 'amount' => '1000'])
        ->assertSessionHasNoErrors();
    $as($carmen)->put("/condominio/cobranza/cuentas/{$expen->id}/mora", ['fee_account_id' => $fees->id, 'grace_days' => 5, 'type' => 'fixed', 'value' => '20', 'is_active' => true])
        ->assertSessionHasNoErrors();

    // 2. Genera las expensas de enero (vencen el 10) y carga el agua por lecturas a Bs. 6,50 el m³.
    $as($carmen)->post('/condominio/cobranza/cargos/generar', ['account_id' => $expen->id, 'period' => '2027-01'])
        ->assertSessionHasNoErrors();
    $as($carmen)->post('/condominio/cobranza/cargos/consumos', [
        'file' => monthCloseConsumptionFile([['unit' => 'A-101', 'previous' => 100, 'current' => 112], ['unit' => 'A-102', 'amount' => '45']]),
        'account_id' => $water->id, 'period' => '2027-01', 'unit_price' => '6.50',
    ])->assertSessionHasNoErrors();

    $charges = $inCondo(fn () => Charge::query()->orderBy('unit_id')->orderBy('account_id')->get()
        ->map(fn (Charge $charge) => [$charge->unit_id, $charge->account_id, $charge->amount, $charge->due_date->toDateString()])->all());
    expect($charges)->toBe([
        [$a101->id, $expen->id, 60_000, '2027-01-10'],
        [$a101->id, $water->id, 7_800, '2027-01-10'],
        [$a102->id, $expen->id, 40_000, '2027-01-10'],
        [$a102->id, $water->id, 4_500, '2027-01-10'],
    ]);
    // Un aviso por generación, cada uno con lo suyo.
    Notification::assertSentToTimes($rosa, ChargesCreated::class, 2);

    // 3. El 8, Rosa avisa que transfirió todo; la contadora lo aprueba y sale el recibo.
    $this->travelTo(CarbonImmutable::parse('2027-01-08 18:30', 'America/La_Paz'));
    $as($rosa)->post('/condominio/cobranza/mis-pagos', [
        'unit_id' => $a101->id, 'method' => 'transfer', 'amount' => '678,00', 'paid_on' => '2027-01-08',
        'reference' => 'TRX-9001', 'notes' => '', 'receipt' => UploadedFile::fake()->image('transferencia.jpg'),
    ])->assertSessionHasNoErrors();
    Notification::assertSentTo($carmen, PaymentRequestSubmitted::class);

    $request = $inCondo(fn () => PaymentRequest::query()->sole());
    $as($carmen)->post("/condominio/cobranza/abonos/solicitudes/{$request->id}/aprobar")->assertSessionHasNoErrors();
    Notification::assertSentTo($rosa, PaymentRequestReviewed::class, fn (PaymentRequestReviewed $notification) => $notification->approved);

    // 4. El 9, Luis paga Bs. 200 en efectivo en la administración: cubre parte de su expensa.
    $this->travelTo(CarbonImmutable::parse('2027-01-09 11:00', 'America/La_Paz'));
    $as($carmen)->post('/condominio/cobranza/abonos', [
        'unit_id' => $a102->id, 'method' => 'cash', 'amount' => '200', 'paid_on' => '2027-01-09', 'reference' => '', 'notes' => '',
    ])->assertSessionHasNoErrors();

    expect($inCondo(fn () => Payment::query()->orderBy('receipt_number')->pluck('receipt_number')->all()))->toBe([1, 2]);

    // 5. El 20 corre la mora: la expensa de Luis venció el 10 y pasaron los 5 días de gracia.
    $this->travelTo(CarbonImmutable::parse('2027-01-20 06:00', 'America/La_Paz'));
    $this->artisan('cobranza:aplicar-mora')->assertSuccessful();
    $this->artisan('cobranza:aplicar-mora')->assertSuccessful();   // repetirla no duplica

    $lateFees = $inCondo(fn () => LateFee::query()->with(['charge', 'feeCharge'])->get());
    expect($lateFees)->toHaveCount(1)
        ->and($lateFees[0]->charge->unit_id)->toBe($a102->id)
        ->and($lateFees[0]->charge->account_id)->toBe($expen->id)
        ->and($lateFees[0]->feeCharge->amount)->toBe(2_000);
    Notification::assertSentTo($luis, LateFeeReminder::class);
    Notification::assertNotSentTo($rosa, LateFeeReminder::class);

    // 6. El cierre: el resumen del mes, el estado de deudas y los indicadores cuadran entre sí.
    $summary = pageProps($as($carmen)->get('/condominio/cobranza/cargos/resumen?year=2027&month=1'));
    $rows = collect($summary['rows']['data'])->keyBy('account_id');
    expect($rows[$expen->id])->toMatchArray(['total' => 100_000, 'collected' => 80_000, 'balance' => 20_000])
        ->and($rows[$water->id])->toMatchArray(['total' => 12_300, 'collected' => 7_800, 'balance' => 4_500])
        ->and($rows[$fees->id])->toMatchArray(['total' => 2_000, 'collected' => 0, 'balance' => 2_000]);

    $debts = pageProps($as($carmen)->get('/condominio/cobranza/abonos/estado-de-deudas'));
    expect($debts['totals'])->toMatchArray(['units' => 2, 'debt' => 26_500])
        ->and($debts['rows']['data'][0])->toMatchArray(['code' => 'A-102', 'debt' => 26_500]);

    $indicators = pageProps($as($carmen)->get('/condominio/cobranza/indicadores'));
    // Lo cobrado del mes y lo que queda por cobrar: lo mismo que el resumen y las deudas.
    expect($indicators['period'])->toMatchArray(['total' => 114_300, 'collected' => 87_800, 'balance' => 26_500])
        ->and($indicators['debts'])->toMatchArray(['debt' => 26_500]);

    // La deuda del mes se exporta para la reunión de directorio.
    $as($carmen)->get('/condominio/exportaciones/nueva/billing.debts?format=xlsx')
        ->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    // 7. Cada propietario ve su estado de cuenta: Rosa al día, Luis con lo que debe.
    $rosaStatement = pageProps($as($rosa)->get("/condominio/cobranza/mis-pagos/estado-de-cuenta/{$a101->id}"))['statement'];
    $luisStatement = pageProps($as($luis)->get("/condominio/cobranza/mis-pagos/estado-de-cuenta/{$a102->id}"))['statement'];

    expect($rosaStatement)->toMatchArray(['debits' => 67_800, 'credits' => 67_800, 'closing' => 0])
        ->and($luisStatement)->toMatchArray(['debits' => 46_500, 'credits' => 20_000, 'closing' => 26_500])
        // Cuadra con el libro.
        ->and($inCondo(fn () => [LedgerBalance::forUnit($a101->id), LedgerBalance::forUnit($a102->id)]))->toBe([0, 26_500]);

    $as($luis)->get("/condominio/cobranza/mis-pagos/estado-de-cuenta/{$a102->id}/pdf")
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    // Rosa no ve la de Luis.
    $as($rosa)->get("/condominio/cobranza/mis-pagos/estado-de-cuenta/{$a102->id}")->assertForbidden();

    // Y en la app: el mismo saldo.
    app('auth')->forgetGuards();
    $token = $luis->createToken('Teléfono', ['*'], now()->addDays(90))->plainTextToken;
    $this->withToken($token)->getJson("/api/v1/units/{$a102->id}/statement", ['X-Condominium-Id' => (string) $condominium->id])
        ->assertOk()
        ->assertJsonPath('data.balance', ['amount' => 26_500, 'currency' => 'BOB']);
});
