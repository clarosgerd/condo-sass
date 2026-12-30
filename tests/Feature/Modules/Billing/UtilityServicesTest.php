<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Enums\ServiceType;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Billing\Models\MeterReading;
use App\Modules\Billing\Models\UtilityMeter;
use App\Modules\Billing\Models\UtilityProvider;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * SP5 (doc 22): servicios del plan Profesional. Cuentas de luz, agua, gas u otro; medidores por
 * vivienda con su empresa; lecturas del mes a mano, que generan el cargo; y el residente ve su
 * consumo en Mis pagos y en la API.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    Notification::fake();
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz', 'currency' => 'BOB']);
    $this->condominium->organization->update(['plan_id' => Plan::query()->where('name', 'Profesional')->value('id')]);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->a101, $this->a102, $this->a103, $this->light] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101']),
        Unit::factory()->create(['code' => 'A-102']),
        Unit::factory()->create(['code' => 'A-103']),
        Account::factory()->create(['code' => 'LUZ', 'name' => 'Luz', 'due_day' => 20, 'service_type' => ServiceType::Electricity]),
    ]);
    ($this->inCondo)(fn () => app(AddResident::class)->handle($this->a101, ['name' => 'Ana', 'email' => 'ana@demo.test', 'relation' => 'owner', 'is_primary' => true, 'is_billing_contact' => true]));

    $this->accountant = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $this->accountant, CondominiumRole::Accountant);
    $this->as = fn (?User $user = null) => $this->actingAs($user ?? $this->accountant)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    $this->delapaz = UtilityProvider::query()->where('slug', 'delapaz')->sole();
});

it('trae el catálogo de empresas del eje troncal', function () {
    expect(UtilityProvider::query()->orderBy('slug')->pluck('slug')->all())->toBe(['cre', 'delapaz', 'elfec', 'epsas', 'saguapac', 'semapa', 'ypfb'])
        ->and($this->delapaz->nit)->toBe('1020613020')
        ->and($this->delapaz->service_type)->toBe(ServiceType::Electricity)
        ->and(UtilityProvider::query()->where('slug', 'ypfb')->value('city'))->toBe('NATIONAL')
        ->and(collect(UtilityProvider::options(ServiceType::Water))->pluck('label')->all())->toBe(['EPSAS · La Paz', 'SAGUAPAC · Santa Cruz', 'SEMAPA · Cochabamba']);
});

it('una cuenta de ingreso puede cobrar un servicio; una de egreso no', function () {
    ($this->as)()->post('/condominio/cobranza/cuentas', ['code' => 'GAS', 'name' => 'Gas', 'type' => 'income', 'due_day' => 15, 'is_active' => true, 'service_type' => 'gas'])->assertRedirect();
    ($this->as)()->post('/condominio/cobranza/cuentas', ['code' => 'LIMP', 'name' => 'Limpieza', 'type' => 'expense', 'due_day' => 15, 'is_active' => true, 'service_type' => 'water'])->assertRedirect();

    ($this->inCondo)(function () {
        expect(Account::query()->where('code', 'GAS')->sole()->service_type)->toBe(ServiceType::Gas)
            ->and(Account::query()->where('code', 'LIMP')->sole()->service_type)->toBeNull();
    });

    // Editarla sin el campo (p. ej. sin el plan que lo muestra) no lo cambia.
    $gas = ($this->inCondo)(fn () => Account::query()->where('code', 'GAS')->sole());
    ($this->as)()->put("/condominio/cobranza/cuentas/{$gas->id}", ['code' => 'GAS', 'name' => 'Gas natural', 'type' => 'income', 'due_day' => 15, 'is_active' => true])->assertRedirect();
    expect(($this->inCondo)(fn () => Account::query()->findOrFail($gas->id)->service_type))->toBe(ServiceType::Gas);
});

it('guarda los medidores de cada vivienda, con una empresa de ese servicio', function () {
    $save = fn (array $meters) => ($this->as)()->put('/condominio/cobranza/servicios/medidores', ['account_id' => $this->light->id, 'meters' => $meters]);

    $save([
        ['unit_id' => $this->a101->id, 'utility_provider_id' => $this->delapaz->id, 'supply_number' => ' 1234567-8 '],
        ['unit_id' => $this->a102->id, 'utility_provider_id' => $this->delapaz->id, 'supply_number' => '7654321-0'],
        ['unit_id' => $this->a103->id, 'utility_provider_id' => null, 'supply_number' => ''],
    ])->assertRedirect('/condominio/cobranza/servicios/medidores?cuenta='.$this->light->id);

    ($this->inCondo)(fn () => expect(UtilityMeter::query()->where('is_active', true)->orderBy('unit_id')->pluck('supply_number')->all())->toBe(['1234567-8', '7654321-0']));

    // Una empresa de agua no sirve para la luz; vaciar la fila saca el medidor.
    $save([['unit_id' => $this->a101->id, 'utility_provider_id' => UtilityProvider::query()->where('slug', 'epsas')->value('id'), 'supply_number' => '1']])
        ->assertSessionHasErrors('meters.0.utility_provider_id');
    $save([['unit_id' => $this->a102->id, 'utility_provider_id' => null, 'supply_number' => '']])->assertRedirect();

    ($this->inCondo)(fn () => expect(UtilityMeter::query()->where('is_active', true)->pluck('unit_id')->all())->toBe([$this->a101->id]));

    ($this->as)()->get('/condominio/cobranza/servicios/medidores?cuenta='.$this->light->id)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('condominium/billing/utilities/meters')
        ->has('providers', 3)
        ->where('rows.0.supply_number', '1234567-8')
        ->where('rows.1.supply_number', null));
});

it('las lecturas del mes generan el cargo, como la planilla, y no se repiten', function () {
    ($this->inCondo)(fn () => MeterReading::query()->create(['account_id' => $this->light->id, 'unit_id' => $this->a101->id, 'period' => '2026-11-01', 'previous' => '50.000', 'current' => '100.000']));
    $page = fn () => ($this->as)()->get("/condominio/cobranza/servicios?cuenta={$this->light->id}&mes=2026-12");

    // La anterior es la actual del mes pasado.
    $page()->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('condominium/billing/utilities/readings')
        ->where('rows.0.code', 'A-101')->where('rows.0.previous', '100')->where('rows.0.charged', false)
        ->where('accounts.0.unit', 'kWh'));

    $store = fn (array $readings) => ($this->as)()->post('/condominio/cobranza/servicios', [
        'account_id' => $this->light->id, 'period' => '2026-12', 'unit_price' => '1,20', 'readings' => $readings,
    ]);

    $store([
        ['unit_id' => $this->a101->id, 'previous' => '100', 'current' => '150,5'],
        ['unit_id' => $this->a102->id, 'amount' => '45'],
        ['unit_id' => $this->a103->id],
    ])->assertRedirect("/condominio/cobranza/servicios?cuenta={$this->light->id}&mes=2026-12")
        ->assertInertiaFlash('utilityReadingsResult.charges', 2)
        ->assertInertiaFlash('utilityReadingsResult.total', 6_060 + 4_500);

    ($this->inCondo)(function () {
        $charges = Charge::query()->where('account_id', $this->light->id)->orderBy('unit_id')->get();

        expect($charges->pluck('amount')->all())->toBe([6_060, 4_500])
            ->and($charges->first()?->due_date->toDateString())->toBe('2026-12-20')
            ->and(LedgerEntry::query()->where('account_id', $this->light->id)->count())->toBe(2)
            ->and(MeterReading::query()->where('period', '2026-12-01')->sole()->current)->toBe('150.500');
    });

    // Lo cobrado ya no se edita, y mandarlo de nuevo es un error.
    $page()->assertInertia(fn (Assert $page) => $page->where('rows.0.charged', true)->where('rows.0.current', '150.5')->where('rows.0.amount', 6_060));
    $store([['unit_id' => $this->a101->id, 'previous' => '100', 'current' => '160']])->assertInertiaFlash('utilityReadingsResult.rows_failed', 1);
    expect(($this->inCondo)(fn () => Charge::query()->where('account_id', $this->light->id)->count()))->toBe(2);
});

it('el residente ve su consumo en Mis pagos y en la API', function () {
    ($this->as)()->post('/condominio/cobranza/servicios', [
        'account_id' => $this->light->id, 'period' => '2026-12', 'unit_price' => '1.20',
        'readings' => [['unit_id' => $this->a101->id, 'previous' => '100', 'current' => '150']],
    ])->assertRedirect();
    $ana = User::query()->where('email', 'ana@demo.test')->sole();
    $ana->forceFill(['email_verified_at' => now()])->save();

    $this->actingAs($ana)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id])->get('/condominio/cobranza/mis-pagos')
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('readings.0.unit', 'A-101')
        ->where('readings.0.account', 'Luz')
        ->where('readings.0.consumption', '50')
        ->where('readings.0.measure', 'kWh')
        ->where('readings.0.amount', 6_000));

    app('auth')->forgetGuards();
    $this->withToken($ana->createToken('iPhone')->plainTextToken)
        ->getJson('/api/v1/charges', ['X-Condominium-Id' => (string) $this->condominium->id])
        ->assertOk()
        ->assertJsonPath('data.0.account.code', 'LUZ')
        ->assertJsonPath('data.0.reading', ['previous' => '100', 'current' => '150', 'consumption' => '50', 'unit' => 'kWh']);
});

it('sin el plan Profesional no hay Servicios: ni en el menú ni por la ruta', function () {
    $menu = fn () => collect(($this->as)()->get('/condominio/cobranza/cuentas')->viewData('page')['props']['navigation'])
        ->flatMap(fn (array $section) => array_column($section['items'], 'title'));

    expect($menu())->toContain('Servicios');

    $this->condominium->organization->update(['plan_id' => Plan::query()->where('name', 'Premium')->value('id')]);

    expect($menu())->not->toContain('Servicios');
    ($this->as)()->get('/condominio/cobranza/servicios')->assertForbidden();
    ($this->as)()->put('/condominio/cobranza/servicios/medidores', ['account_id' => $this->light->id, 'meters' => []])->assertForbidden();
});
