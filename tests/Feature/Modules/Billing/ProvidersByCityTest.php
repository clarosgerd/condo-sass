<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\ExtractUtilityBill;
use App\Modules\Billing\Enums\ServiceType;
use App\Modules\Billing\Enums\UtilityBillStatus;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\UtilityBill;
use App\Modules\Billing\Models\UtilityProvider;
use App\Modules\Billing\Support\Bills\BillReader;
use App\Modules\Billing\Support\Bills\UnreadableBill;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Plan;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;

/*
 * SC1 (doc 23): el condominio tiene su ciudad (su departamento) y las empresas de servicios de esa
 * ciudad y las nacionales se ofrecen primero. Las demás no se ocultan: van en «Otras ciudades».
 */

beforeEach(function () {
    Notification::fake();
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz', 'city' => 'SCZ']);
    $this->condominium->organization->update(['plan_id' => Plan::query()->where('name', 'Profesional')->value('id')]);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => app(TenantContext::class)->run($this->condominium->id, $callback);
    $this->light = ($this->inCondo)(fn () => Account::factory()->create(['code' => 'LUZ', 'name' => 'Luz', 'service_type' => ServiceType::Electricity]));

    $this->admin = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $this->admin, CondominiumRole::Admin);
    $this->as = fn () => $this->actingAs($this->admin)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
});

it('con ciudad, primero sus empresas y las nacionales, después las otras; sin ciudad, todas por nombre', function () {
    $labels = fn (array $options) => array_map(fn (array $option) => $option['label'].' ('.($option['group'] ?? '-').')', $options);

    expect($labels(UtilityProvider::options(ServiceType::Electricity, 'SCZ')))->toBe([
        'CRE · Santa Cruz (here)', 'DELAPAZ · La Paz (other)', 'ELFEC · Cochabamba (other)',
    ])->and($labels(UtilityProvider::options(ServiceType::Water, 'CBBA')))->toBe([
        'SEMAPA · Cochabamba (here)', 'EPSAS · La Paz (other)', 'SAGUAPAC · Santa Cruz (other)',
    ])->and($labels(UtilityProvider::options(ServiceType::Gas, 'TJA')))->toBe([
        'YPFB · Nacional (here)',
    ])->and($labels(UtilityProvider::options(ServiceType::Electricity)))->toBe([
        'CRE · Santa Cruz (-)', 'DELAPAZ · La Paz (-)', 'ELFEC · Cochabamba (-)',
    ]);
});

it('Medidores muestra la ciudad del condominio y sus empresas primero', function () {
    ($this->as)()->get("/condominio/cobranza/servicios/medidores?cuenta={$this->light->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('condominium/billing/utilities/meters')
        ->where('city', 'Santa Cruz')
        ->where('providers.0.label', 'CRE · Santa Cruz')
        ->where('providers.0.group', 'here')
        ->where('providers.1.group', 'other'));

    $this->condominium->update(['city' => null]);

    ($this->as)()->get("/condominio/cobranza/servicios/medidores?cuenta={$this->light->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('city', null)
        ->where('providers.0.label', 'CRE · Santa Cruz')
        ->where('providers.0.group', null));
});

it('la administración elige o borra la ciudad en los ajustes; una que no existe no se acepta', function () {
    $data = fn (array $overrides) => [
        'name' => 'Torres del Norte', 'country' => 'BO', 'currency' => 'BOB', 'timezone' => 'America/La_Paz',
        'unit_label' => 'departamento', 'address' => null, ...$overrides,
    ];

    ($this->as)()->get('/condominio/ajustes')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('condominium.city', 'SCZ')
        ->where('options.departments.0', ['value' => 'LPZ', 'label' => 'La Paz'])
        ->has('options.departments', 9));

    ($this->as)()->put('/condominio/ajustes', $data(['city' => 'CBBA']))->assertSessionHasNoErrors();
    expect($this->condominium->refresh()->city)->toBe('CBBA');

    ($this->as)()->put('/condominio/ajustes', $data(['city' => 'XX']))->assertSessionHasErrors('city');
    expect($this->condominium->refresh()->city)->toBe('CBBA');

    ($this->as)()->put('/condominio/ajustes', $data(['city' => '']))->assertSessionHasNoErrors();
    expect($this->condominium->refresh()->city)->toBeNull();
});

it('la base rechaza una ciudad que no existe, en el condominio y en la empresa', function () {
    // Cada una en su punto de guardado: en Postgres, un error deja abortada la transacción del test.
    expect(fn () => DB::transaction(fn () => DB::table('condominiums')->where('id', $this->condominium->id)->update(['city' => 'XX'])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('utility_providers')->where('slug', 'cre')->update(['city' => 'XX'])))->toThrow(QueryException::class);

    // Las empresas ya pueden ser de cualquier departamento.
    DB::table('utility_providers')->where('slug', 'cre')->update(['city' => 'CHQ']);
    expect(UtilityProvider::query()->where('slug', 'cre')->value('city'))->toBe('CHQ');
});

it('la app recibe la ciudad del condominio', function () {
    Sanctum::actingAs($this->admin);

    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.memberships.0.condominium.city', 'SCZ');
});

it('a la lectura con IA le pasa primero las empresas de la ciudad del condominio', function () {
    Storage::fake('local');
    $reader = new class implements BillReader
    {
        /** @var list<string> */
        public array $providers = [];

        public function available(): bool
        {
            return true;
        }

        public function read(string $absolutePath, string $mime, string $text, array $providers, ?string $detected): array
        {
            $this->providers = $providers;

            throw new UnreadableBill('de prueba');
        }
    };
    app()->instance(BillReader::class, $reader);

    $bill = ($this->inCondo)(function () {
        $path = UploadedFile::fake()->image('aviso.jpg')->store('condominiums/'.$this->condominium->id.'/utility-bills', 'local');

        return UtilityBill::query()->create(['path' => $path, 'original_name' => 'aviso.jpg', 'mime' => 'image/jpeg', 'size' => 10, 'status' => UtilityBillStatus::Pending]);
    });
    ($this->inCondo)(fn () => app(ExtractUtilityBill::class)->handle($bill));

    expect(array_slice($reader->providers, 0, 3))->toBe(['CRE', 'SAGUAPAC', 'YPFB']);
});
