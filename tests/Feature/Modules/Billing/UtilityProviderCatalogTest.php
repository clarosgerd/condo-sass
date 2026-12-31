<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Enums\ServiceType;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\UtilityMeter;
use App\Modules\Billing\Models\UtilityProvider;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * SC2 (doc 23): el superadmin mantiene el catálogo de empresas de servicios. Una empresa nueva
 * aparece en Medidores de su ciudad; una en uso no se borra, se desactiva, y los medidores que ya la
 * tienen la conservan.
 */

beforeEach(function () {
    Notification::fake();
    $this->superadmin = User::factory()->superadmin()->create();
    $this->cessa = [
        'name' => 'CESSA', 'legal_name' => 'Compañía Eléctrica Sucre S.A.', 'nit' => '1000000001', 'city' => 'CHQ',
        'service_type' => 'electricity', 'supply_label' => 'Nro. de cliente', 'keywords' => '', 'is_active' => '1',
    ];

    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz', 'city' => 'CHQ']);
    $this->condominium->organization->update(['plan_id' => Plan::query()->where('name', 'Profesional')->value('id')]);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => app(TenantContext::class)->run($this->condominium->id, $callback);
    [$this->a101, $this->a102, $this->light] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101']),
        Unit::factory()->create(['code' => 'A-102']),
        Account::factory()->create(['code' => 'LUZ', 'name' => 'Luz', 'service_type' => ServiceType::Electricity]),
    ]);
    $this->admin = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $this->admin, CondominiumRole::Admin);
    $this->asAdmin = fn () => $this->actingAs($this->admin)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
});

it('solo el superadmin entra al catálogo, y lo ve en el menú de la plataforma', function () {
    $this->actingAs($this->superadmin)->get('/plataforma/empresas-de-servicios')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('platform/utility-providers/index')
        ->has('providers', 7)
        ->has('options.cities', 10)
        ->where('options.services', [['value' => 'electricity', 'label' => 'Luz'], ['value' => 'water', 'label' => 'Agua'], ['value' => 'gas', 'label' => 'Gas']])
        ->where('navigation', fn ($sections) => collect($sections)->flatMap(fn ($section) => $section['items'])->contains(fn ($item) => $item['title'] === 'Empresas de servicios')));

    $this->actingAs($this->admin)->get('/plataforma/empresas-de-servicios')->assertForbidden();
    $this->actingAs($this->admin)->post('/plataforma/empresas-de-servicios', $this->cessa)->assertForbidden();
    expect(UtilityProvider::query()->where('name', 'CESSA')->exists())->toBeFalse();
});

it('filtra por ciudad y por servicio', function () {
    $this->actingAs($this->superadmin)->get('/plataforma/empresas-de-servicios?ciudad=SCZ')->assertInertia(fn (Assert $page) => $page
        ->where('providers', fn ($providers) => collect($providers)->pluck('name')->sort()->values()->all() === ['CRE', 'SAGUAPAC']));
    $this->actingAs($this->superadmin)->get('/plataforma/empresas-de-servicios?servicio=gas')->assertInertia(fn (Assert $page) => $page
        ->where('providers', fn ($providers) => collect($providers)->pluck('name')->all() === ['YPFB'])
        ->where('filters.servicio', 'gas'));
});

it('una empresa nueva queda lista: unidad del servicio, slug y palabras clave, y aparece primero en Medidores de su ciudad', function () {
    $this->actingAs($this->superadmin)->post('/plataforma/empresas-de-servicios', $this->cessa)
        ->assertSessionHasNoErrors()->assertRedirect('/plataforma/empresas-de-servicios');

    $cessa = UtilityProvider::query()->where('name', 'CESSA')->sole();
    expect($cessa->slug)->toBe('cessa')
        ->and($cessa->unit)->toBe('kWh')
        ->and($cessa->keywords)->toBe(['CESSA', 'Compañía Eléctrica Sucre S.A.'])
        ->and($cessa->is_active)->toBeTrue();

    ($this->asAdmin)()->get("/condominio/cobranza/servicios/medidores?cuenta={$this->light->id}")->assertInertia(fn (Assert $page) => $page
        ->where('city', 'Chuquisaca')
        ->where('providers.0', ['value' => $cessa->id, 'label' => 'CESSA · Chuquisaca', 'supply_label' => 'Nro. de cliente', 'group' => 'here']));
});

it('las palabras clave llevan siempre el nombre, sin repetidas', function () {
    $this->actingAs($this->superadmin)->post('/plataforma/empresas-de-servicios', [...$this->cessa, 'keywords' => "cessa, Electricidad Sucre\n\nElectricidad sucre"])
        ->assertSessionHasNoErrors();

    expect(UtilityProvider::query()->where('name', 'CESSA')->sole()->keywords)->toBe(['CESSA', 'Electricidad Sucre']);
});

it('rechaza un nombre repetido, un NIT de otra activa o con letras, otro servicio y una ciudad que no existe', function (array $overrides, string $field) {
    $this->actingAs($this->superadmin)->post('/plataforma/empresas-de-servicios', [...$this->cessa, ...$overrides])->assertSessionHasErrors($field);

    expect(UtilityProvider::query()->count())->toBe(7);
})->with([
    'nombre repetido' => [['name' => 'DELAPAZ'], 'name'],
    'NIT de DELAPAZ' => [['nit' => '1020613020'], 'nit'],
    'NIT con letras' => [['nit' => '12-34A'], 'nit'],
    'otro servicio' => [['service_type' => 'other'], 'service_type'],
    'ciudad inventada' => [['city' => 'XX'], 'city'],
]);

it('editar conserva el slug; desactivada no se ofrece, pero el medidor que ya la tiene la conserva', function () {
    $elfec = UtilityProvider::query()->where('slug', 'elfec')->sole();
    ($this->inCondo)(fn () => UtilityMeter::query()->create(['account_id' => $this->light->id, 'unit_id' => $this->a101->id, 'utility_provider_id' => $elfec->id, 'supply_number' => '111']));

    // Sin la casilla, queda desactivada.
    $this->actingAs($this->superadmin)->put("/plataforma/empresas-de-servicios/{$elfec->id}", [
        'name' => 'ELFEC S.A.', 'legal_name' => $elfec->legal_name, 'nit' => $elfec->nit, 'city' => 'CBBA',
        'service_type' => 'electricity', 'supply_label' => 'NUS', 'keywords' => 'ELFEC',
    ])->assertSessionHasNoErrors();
    expect($elfec->refresh()->slug)->toBe('elfec')->and($elfec->name)->toBe('ELFEC S.A.')->and($elfec->is_active)->toBeFalse()
        ->and(collect(UtilityProvider::options(ServiceType::Electricity))->pluck('value')->all())->not->toContain($elfec->id);

    ($this->asAdmin)()->get("/condominio/cobranza/servicios/medidores?cuenta={$this->light->id}")->assertInertia(fn (Assert $page) => $page
        ->where('providers', fn ($providers) => collect($providers)->contains('label', 'ELFEC S.A. · Cochabamba (desactivada)')));

    $save = fn (int $unitId) => ($this->asAdmin)()->put('/condominio/cobranza/servicios/medidores', [
        'account_id' => $this->light->id,
        'meters' => [['unit_id' => $unitId, 'utility_provider_id' => $elfec->id, 'supply_number' => '111']],
    ]);
    $save($this->a101->id)->assertSessionHasNoErrors();
    $save($this->a102->id)->assertSessionHasErrors('meters.0.utility_provider_id');
});

it('borra una empresa sin uso; una con medidores no', function () {
    $this->actingAs($this->superadmin)->post('/plataforma/empresas-de-servicios', $this->cessa);
    $cessa = UtilityProvider::query()->where('name', 'CESSA')->sole();
    $cre = UtilityProvider::query()->where('slug', 'cre')->sole();
    ($this->inCondo)(fn () => UtilityMeter::query()->create(['account_id' => $this->light->id, 'unit_id' => $this->a101->id, 'utility_provider_id' => $cre->id, 'supply_number' => '9']));

    $this->actingAs($this->superadmin)->get("/plataforma/empresas-de-servicios/{$cre->id}/editar")->assertInertia(fn (Assert $page) => $page->where('in_use', true));
    $this->actingAs($this->superadmin)->delete("/plataforma/empresas-de-servicios/{$cre->id}")->assertForbidden();
    $this->actingAs($this->superadmin)->delete("/plataforma/empresas-de-servicios/{$cessa->id}")->assertRedirect('/plataforma/empresas-de-servicios');

    expect(UtilityProvider::query()->whereKey($cre->id)->exists())->toBeTrue()
        ->and(UtilityProvider::query()->whereKey($cessa->id)->exists())->toBeFalse();
});
