<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Models\LostFoundPost;
use App\Modules\Access\Models\UnitPet;
use App\Modules\Access\Models\UnitVehicle;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * PV1 (ACC-20): mascotas y vehículos por vivienda. Los carga cada residente (los suyos) y la
 * administración (los de cualquiera); los ven la vivienda, portería y la administración.
 */

beforeEach(function () {
    Notification::fake();
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-12-26 10:00', 'America/La_Paz')->utc());
    [$this->a, $this->b] = Condominium::factory()->count(2)->create(['name' => 'Torres del Sol', 'timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => app(TenantContext::class)->run(($condominium ?? $this->a)->id, $callback);
    $this->member = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->a, $user, $role);

        return $user;
    };
    $this->resident = function (Unit $unit, string $name, ?Condominium $condominium = null) {
        $user = ($this->in)(fn () => app(AddResident::class)->handle($unit, ['name' => $name, 'email' => Str::slug($name).'@example.test', 'relation' => 'owner', 'is_primary' => true]), $condominium)->user;
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    };
    $this->login = fn (User $user) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->a->id]);
    $this->api = function (User $user, string $method, string $uri, array $body = []): TestResponse {
        app('auth')->forgetGuards();

        return $this->withToken($user->createToken('Teléfono')->plainTextToken)
            ->json($method, '/api/v1/'.$uri, $body, ['X-Condominium-Id' => (string) $this->a->id]);
    };
    $this->admin = ($this->member)(CondominiumRole::Admin);
    $this->guard = ($this->member)(CondominiumRole::Guard);
    $this->board = ($this->member)(CondominiumRole::Board);
    [$this->a101, $this->a102] = ($this->in)(fn () => [Unit::factory()->create(['code' => 'A-101']), Unit::factory()->create(['code' => 'A-102'])]);
    $this->rosa = ($this->resident)($this->a101, 'Rosa Vecina');
    $this->juan = ($this->resident)($this->a102, 'Juan Vecino');
    $this->page = function (User $user, string $query = ''): array {
        $props = [];
        ($this->login)($user)->get('/condominio/mascotas-y-vehiculos'.$query)->assertOk()
            ->assertInertia(function (Assert $page) use (&$props) {
                $props = $page->toArray()['props'];
            });

        return $props;
    };
    $this->luna = ['name' => 'Luna', 'species' => 'dog', 'description' => 'Salchicha marrón'];
    $this->yaris = ['plate' => '2345 abc', 'kind' => 'car', 'description' => 'Toyota Yaris blanco'];
    $this->pet = fn () => ($this->in)(fn () => UnitPet::query()->latest('id')->firstOrFail());
    $this->vehicle = fn () => ($this->in)(fn () => UnitVehicle::query()->latest('id')->firstOrFail());
});

it('el residente carga los de su vivienda; los vecinos no los ven, portería busca la placa', function () {
    ($this->login)($this->rosa)->post('/condominio/mascotas-y-vehiculos/mascotas', [...$this->luna, 'photo' => UploadedFile::fake()->image('luna.jpg')])->assertRedirect();
    ($this->login)($this->rosa)->post('/condominio/mascotas-y-vehiculos/vehiculos', $this->yaris)->assertRedirect();

    $pet = ($this->pet)();
    expect($pet->unit_id)->toBe($this->a101->id)->and(($this->vehicle)()->plate)->toBe('2345ABC');
    Storage::disk('local')->assertExists((string) $pet->photo_path);

    $mine = ($this->page)($this->rosa);
    expect($mine['pets'][0])->toMatchArray(['name' => 'Luna', 'unit' => 'A-101', 'can' => ['update' => true, 'delete' => true]])
        ->and($mine['vehicles'][0]['plate'])->toBe('2345ABC')
        ->and($mine['can'])->toBe(['create' => true, 'view_all' => false, 'report_lost' => true]);

    $neighbor = ($this->page)($this->juan);
    expect($neighbor['pets'])->toBe([])->and($neighbor['vehicles'])->toBe([]);
    ($this->login)($this->juan)->get($mine['pets'][0]['photo_url'])->assertForbidden();
    ($this->login)($this->board)->get('/condominio/mascotas-y-vehiculos')->assertForbidden();

    // Portería ve todos y busca por placa (como la escriba) o por vivienda; no edita.
    $byPlate = ($this->page)($this->guard, '?buscar=2345%20ab');
    expect($byPlate['vehicles'][0])->toMatchArray(['plate' => '2345ABC', 'unit' => 'A-101', 'can' => ['update' => false, 'delete' => false]])
        ->and($byPlate['pets'])->toBe([])
        ->and(($this->page)($this->guard, '?buscar=A-101')['pets'][0]['name'])->toBe('Luna')
        ->and(($this->page)($this->guard, '?buscar=9999')['vehicles'])->toBe([]);
    ($this->login)($this->guard)->get($mine['pets'][0]['photo_url'])->assertOk();
    ($this->login)($this->guard)->post('/condominio/mascotas-y-vehiculos/vehiculos', [...$this->yaris, 'plate' => '1111AAA'])->assertForbidden();

    // En la portería, la placa trae su vivienda.
    ($this->login)($this->guard)->get('/condominio/porteria')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('resident_plates', [['plate' => '2345ABC', 'unit' => 'A-101', 'kind_label' => 'Auto', 'description' => 'Toyota Yaris blanco']]));
});

it('cada uno carga solo en su vivienda, la administración en cualquiera, y la placa no se repite', function () {
    ($this->login)($this->rosa)->post('/condominio/mascotas-y-vehiculos/vehiculos', [...$this->yaris, 'unit_id' => $this->a102->id])->assertSessionHasErrors('unit_id');
    ($this->login)($this->admin)->post('/condominio/mascotas-y-vehiculos/vehiculos', $this->yaris)->assertSessionHasErrors('unit_id');
    ($this->login)($this->admin)->post('/condominio/mascotas-y-vehiculos/vehiculos', [...$this->yaris, 'unit_id' => $this->a102->id])->assertSessionHasNoErrors();
    ($this->login)($this->rosa)->post('/condominio/mascotas-y-vehiculos/vehiculos', [...$this->yaris, 'plate' => '2345-abc '])->assertSessionHasNoErrors();
    ($this->login)($this->rosa)->post('/condominio/mascotas-y-vehiculos/vehiculos', $this->yaris)->assertSessionHasErrors(['plate' => 'Esa placa ya está registrada en el condominio.']);
    ($this->login)($this->rosa)->post('/condominio/mascotas-y-vehiculos/vehiculos', [...$this->yaris, 'plate' => 'AB.12'])->assertSessionHasErrors('plate');

    $juans = ($this->in)(fn () => UnitVehicle::query()->where('unit_id', $this->a102->id)->firstOrFail());
    ($this->login)($this->rosa)->put("/condominio/mascotas-y-vehiculos/vehiculos/{$juans->id}", $this->yaris)->assertForbidden();
    ($this->login)($this->rosa)->delete("/condominio/mascotas-y-vehiculos/vehiculos/{$juans->id}")->assertForbidden();
    ($this->login)($this->juan)->put("/condominio/mascotas-y-vehiculos/vehiculos/{$juans->id}", [...$this->yaris, 'description' => 'Toyota Yaris gris'])->assertSessionHasNoErrors();
    expect($juans->refresh()->description)->toBe('Toyota Yaris gris');

    // La administración ve y corrige los de cualquiera, también filtrando por vivienda.
    $admin = ($this->page)($this->admin, '?vivienda='.$this->a102->id);
    expect($admin['vehicles'])->toHaveCount(1)->and($admin['vehicles'][0]['can'])->toBe(['update' => true, 'delete' => true])
        ->and($admin['units'])->toHaveCount(2);
    ($this->login)($this->admin)->delete("/condominio/mascotas-y-vehiculos/vehiculos/{$juans->id}")->assertRedirect();
    expect(($this->in)(fn () => UnitVehicle::query()->count()))->toBe(1);
});

it('la foto se reemplaza, se saca y se borra con la mascota', function () {
    ($this->login)($this->rosa)->post('/condominio/mascotas-y-vehiculos/mascotas', [...$this->luna, 'photo' => UploadedFile::fake()->image('luna.jpg')]);
    $pet = ($this->pet)();
    $first = (string) $pet->photo_path;

    ($this->login)($this->juan)->post("/condominio/mascotas-y-vehiculos/mascotas/{$pet->id}", $this->luna)->assertForbidden();
    ($this->login)($this->rosa)->post("/condominio/mascotas-y-vehiculos/mascotas/{$pet->id}", [...$this->luna, 'photo' => UploadedFile::fake()->image('luna2.png')])->assertSessionHasNoErrors();
    $second = (string) $pet->refresh()->photo_path;
    Storage::disk('local')->assertMissing($first);
    Storage::disk('local')->assertExists($second);

    // Editar sin foto la deja; con remove_photo, se saca.
    ($this->login)($this->rosa)->post("/condominio/mascotas-y-vehiculos/mascotas/{$pet->id}", [...$this->luna, 'name' => 'Lunita']);
    expect($pet->refresh()->photo_path)->toBe($second)->and($pet->name)->toBe('Lunita');
    ($this->login)($this->rosa)->post("/condominio/mascotas-y-vehiculos/mascotas/{$pet->id}", [...$this->luna, 'remove_photo' => true]);
    expect($pet->refresh()->photo_path)->toBeNull();
    Storage::disk('local')->assertMissing($second);

    ($this->login)($this->rosa)->post("/condominio/mascotas-y-vehiculos/mascotas/{$pet->id}", [...$this->luna, 'photo' => UploadedFile::fake()->create('virus.pdf', 10, 'application/pdf')])->assertSessionHasErrors('photo');
    ($this->login)($this->rosa)->post("/condominio/mascotas-y-vehiculos/mascotas/{$pet->id}", [...$this->luna, 'photo' => UploadedFile::fake()->image('luna3.jpg')]);
    $third = (string) $pet->refresh()->photo_path;
    ($this->login)($this->rosa)->delete("/condominio/mascotas-y-vehiculos/mascotas/{$pet->id}")->assertRedirect();
    Storage::disk('local')->assertMissing($third);
    expect(($this->in)(fn () => UnitPet::query()->count()))->toBe(0);
});

it('«Se perdió» abre el aviso cargado y usa una copia de la foto', function () {
    ($this->login)($this->rosa)->post('/condominio/mascotas-y-vehiculos/mascotas', [...$this->luna, 'photo' => UploadedFile::fake()->image('luna.jpg')]);
    $pet = ($this->pet)();

    ($this->login)($this->rosa)->get("/condominio/perdidos-y-encontrados?mascota={$pet->id}")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('prefill.pet_id', $pet->id)->where('prefill.title', 'Perro Luna')
            ->where('prefill.subject', 'pet')->where('prefill.show_unit', true)->where('prefill.unit_id', (string) $this->a101->id));
    ($this->login)($this->juan)->get("/condominio/perdidos-y-encontrados?mascota={$pet->id}")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('prefill', null));

    $post = ['kind' => 'lost', 'subject' => 'pet', 'title' => 'Perro Luna', 'show_unit' => true, 'pet_id' => $pet->id];
    ($this->login)($this->juan)->post('/condominio/perdidos-y-encontrados', $post)->assertForbidden();
    ($this->login)($this->rosa)->post('/condominio/perdidos-y-encontrados', $post)->assertRedirect('/condominio/perdidos-y-encontrados');

    $notice = ($this->in)(fn () => LostFoundPost::query()->firstOrFail());
    expect($notice->photo_path)->not->toBeNull()->not->toBe($pet->photo_path)->and($notice->unit_id)->toBe($this->a101->id);
    Storage::disk('local')->assertExists((string) $notice->photo_path);

    // Borrar la mascota no le saca la foto al aviso.
    ($this->login)($this->rosa)->delete("/condominio/mascotas-y-vehiculos/mascotas/{$pet->id}");
    Storage::disk('local')->assertExists((string) $notice->photo_path);
});

it('la app carga y lista, con la foto firmada; portería busca la placa', function () {
    ($this->api)($this->rosa, 'POST', 'household/pets', [...$this->luna, 'photo' => UploadedFile::fake()->image('luna.jpg')])->assertCreated()
        ->assertJsonPath('data.name', 'Luna')->assertJsonPath('data.unit', 'A-101');
    $vehicle = ($this->api)($this->rosa, 'POST', 'household/vehicles', $this->yaris)->assertCreated()
        ->assertJsonPath('data.plate', '2345ABC')->json('data.id');
    ($this->api)($this->rosa, 'POST', 'household/vehicles', $this->yaris)->assertUnprocessable()->assertJsonPath('error.fields.plate.0', 'Esa placa ya está registrada en el condominio.');

    $url = ($this->api)($this->rosa, 'GET', 'household')->assertOk()
        ->assertJsonCount(1, 'data.pets')->assertJsonCount(1, 'data.vehicles')->json('data.pets.0.photo_url');
    app('auth')->forgetGuards();
    $this->get($url)->assertOk();

    ($this->api)($this->juan, 'GET', 'household')->assertOk()->assertJsonCount(0, 'data.pets')->assertJsonCount(0, 'data.vehicles');
    ($this->api)($this->guard, 'GET', 'household?q=2345ABC')->assertOk()->assertJsonPath('data.vehicles.0.unit', 'A-101');
    ($this->api)($this->juan, 'PUT', "household/vehicles/{$vehicle}", $this->yaris)->assertForbidden();
    ($this->api)($this->rosa, 'PUT', "household/vehicles/{$vehicle}", [...$this->yaris, 'kind' => 'motorcycle'])->assertOk()->assertJsonPath('data.kind_label', 'Moto');
    ($this->api)($this->rosa, 'DELETE', "household/vehicles/{$vehicle}")->assertNoContent();
    ($this->api)($this->board, 'GET', 'household')->assertForbidden();
});
