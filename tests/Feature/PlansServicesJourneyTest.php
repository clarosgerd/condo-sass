<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Enums\UtilityBillStatus;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\UtilityBill;
use App\Modules\Billing\Models\UtilityMeter;
use App\Modules\Billing\Support\Bills\BillReader;
use App\Modules\Billing\Support\Bills\ClaudeBillReader;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\UnitResident;
use App\Modules\Tenancy\Support\DemoDates;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * SP7 (doc 22): el recorrido de docs/demo-planes-y-servicios.md sobre la Demo recién reiniciada.
 * La administración ve los servicios del plan, confirma la factura de ejemplo, sube otra (la IA,
 * simulada, la lee), carga las lecturas del resto y el residente ve su consumo.
 */

it('de la factura al consumo del residente, en la Demo', function () {
    $this->travelTo(CarbonImmutable::now('America/La_Paz')->startOfMonth()->setDay(16)->setTime(10, 0));
    Storage::fake('local');
    Notification::fake();
    app()->detectEnvironment(fn () => 'production');
    $this->artisan('plataforma:reiniciar-demo', ['--force' => true])->assertSuccessful();
    app()->detectEnvironment(fn () => 'testing');

    $demo = Organization::query()->where('plan_id', Plan::query()->where('is_demo', true)->value('id'))->sole();
    $torres = $demo->condominiums()->where('name', 'Torres del Sur')->sole();
    $in = fn (Closure $callback) => app(TenantContext::class)->run($torres->id, $callback);
    $as = fn (string $who) => $this->actingAs(User::query()->where('email', "{$who}@prueba.test")->sole())
        ->withSession([ResolveCondominium::SESSION_KEY => $torres->id]);
    $month = DemoDates::ym();
    $light = $in(fn () => Account::query()->where('code', 'LUZ')->sole());

    // 1. La Demo tiene todas las funciones: Servicios está en el menú.
    $as('admin')->get('/condominio/cobranza/servicios')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('tenant.isDemo', true)
        ->where('accounts.0.label', 'AGUA · Consumo de agua')
        ->where('accounts.1.label', 'LUZ · Luz'));

    // 2. Los medidores de luz, con DELAPAZ.
    $as('admin')->get("/condominio/cobranza/servicios/medidores?cuenta={$light->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('rows.0.utility_provider_id', fn ($id) => $id !== null)
        ->where('rows.0.supply_number', '4120300'));

    // 3. La factura de ejemplo, ya leída: se revisa y se confirma.
    $bill = $in(fn () => UtilityBill::query()->where('status', UtilityBillStatus::Extracted)->sole());
    $as('admin')->get("/condominio/cobranza/servicios/facturas/{$bill->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('bill.provider', 'DELAPAZ')
        ->where('bill.amount_input', '170.40'));
    $as('admin')->post("/condominio/cobranza/servicios/facturas/{$bill->id}/confirmar", [
        'account_id' => $light->id, 'unit_id' => $bill->unit_id, 'period' => $month, 'supply_number' => $bill->supply_number,
        'previous' => rtrim(rtrim((string) $bill->previous, '0'), '.'), 'current' => rtrim(rtrim((string) $bill->current, '0'), '.'), 'amount' => '170.40',
    ])->assertSessionHasNoErrors()->assertRedirect('/condominio/cobranza/servicios/facturas');

    // 4. Sube la foto del aviso de otra vivienda; la IA (simulada) la lee y encuentra el medidor.
    $second = $in(fn () => UtilityMeter::query()->where('account_id', $light->id)->orderBy('id')->skip(1)->firstOrFail());
    app()->instance(BillReader::class, new ClaudeBillReader('sk-test', 'claude-opus-5-6', new GuzzleClient(['handler' => HandlerStack::create(new MockHandler([
        new Response(200, ['Content-Type' => 'application/json'], (string) json_encode([
            'id' => 'msg_demo', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6', 'stop_reason' => 'end_turn', 'stop_sequence' => null,
            'usage' => ['input_tokens' => 900, 'output_tokens' => 80],
            'content' => [['type' => 'text', 'text' => json_encode([
                'provider' => 'DELAPAZ', 'service_type' => 'electricity', 'account_number' => $second->supply_number, 'billing_period' => $month,
                'previous_reading' => null, 'current_reading' => null, 'consumption' => 98, 'unit' => 'kWh', 'total_amount_bs' => 117.6, 'due_date' => null,
            ])]],
        ])),
    ]))])));
    $as('admin')->post('/condominio/cobranza/servicios/facturas', ['files' => [UploadedFile::fake()->image('aviso.jpg')]])->assertRedirect();
    $read = $in(fn () => UtilityBill::query()->where('status', UtilityBillStatus::Extracted)->sole());
    expect($read->unit_id)->toBe($second->unit_id)->and($read->amount)->toBe(11_760);
    $as('admin')->post("/condominio/cobranza/servicios/facturas/{$read->id}/confirmar", [
        'account_id' => $light->id, 'unit_id' => $read->unit_id, 'period' => $month, 'amount' => '117.60',
    ])->assertSessionHasNoErrors();

    // 5. El resto, a mano: la anterior viene del mes pasado; las dos de las facturas ya están cobradas.
    $rows = $as('admin')->get("/condominio/cobranza/servicios?cuenta={$light->id}&mes={$month}")->viewData('page')['props']['rows'];
    expect(collect($rows)->where('charged', true)->pluck('unit_id')->sort()->values()->all())->toBe(collect([$bill->unit_id, $second->unit_id])->sort()->values()->all())
        ->and(collect($rows)->every(fn (array $row) => $row['previous'] !== null))->toBeTrue();

    $readings = collect($rows)->where('charged', false)->map(fn (array $row) => ['unit_id' => $row['unit_id'], 'previous' => $row['previous'], 'current' => (string) ((float) $row['previous'] + 100)])->values()->all();
    $as('admin')->post('/condominio/cobranza/servicios', ['account_id' => $light->id, 'period' => $month, 'unit_price' => '1.20', 'readings' => $readings])
        ->assertInertiaFlash('utilityReadingsResult.charges', count($readings))
        ->assertInertiaFlash('utilityReadingsResult.rows_failed', 0);

    expect($in(fn () => Charge::query()->where('account_id', $light->id)->count()))->toBe(count($rows));

    // 6. El residente ve su consumo de luz en Mis pagos.
    $owner = User::query()->where('email', 'propietario@prueba.test')->sole();
    $unitId = $in(fn () => UnitResident::query()->where('user_id', $owner->id)->value('unit_id'));
    $as('propietario')->get('/condominio/cobranza/mis-pagos')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('readings', fn ($list) => collect($list)->contains(fn (array $reading) => $reading['account'] === 'Luz' && $reading['measure'] === 'kWh' && $reading['period'] === $month)));
    expect($unitId)->not->toBeNull();
});
