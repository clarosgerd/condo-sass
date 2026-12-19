<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\RestrictedPerson;
use App\Modules\Access\Models\Visit;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
 * M3 (API v1, 04-api-movil §6): ingresos, salidas y restringidos para la app del guardia, con las
 * mismas reglas que la web.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-18 15:00', 'America/La_Paz'));
    $this->tenant = app(TenantContext::class);
    [$this->a, $this->b] = Condominium::factory()->count(2)->create();
    app(EnsureDefaultAccessPoint::class)->handle($this->a->id);
    app(EnsureDefaultAccessPoint::class)->handle($this->b->id);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => $this->tenant->run(($condominium ?? $this->a)->id, $callback);

    $this->point = ($this->in)(fn () => AccessPoint::query()->sole());
    $this->unit = ($this->in)(fn () => Unit::factory()->create(['code' => 'A-101']));

    $this->member = function (CondominiumRole $role): User {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->a, $user, $role);

        return $user;
    };
    $this->guard = ($this->member)(CondominiumRole::Guard);
    $this->api = function (string $method, string $uri, array $data = [], ?User $user = null, ?Condominium $condominium = null): TestResponse {
        app('auth')->forgetGuards();
        $token = ($user ?? $this->guard)->createToken('Android')->plainTextToken;

        return $this->withToken($token)->json($method, '/api/v1/guard/'.$uri, $data, ['X-Condominium-Id' => (string) ($condominium ?? $this->a)->id]);
    };
    $this->entry = fn (array $data = []) => [
        'client_uuid' => (string) Str::uuid7(), 'type' => 'person', 'document' => '5123456',
        'access_point_id' => $this->point->id, ...$data,
    ];
    $this->visit = fn (?Condominium $condominium = null) => ($this->in)(fn () => Visit::query()->create([
        'client_uuid' => (string) Str::uuid7(), 'document' => '777', 'entered_at' => now()->subHour(),
        'access_point_id' => AccessPoint::query()->sole()->id,
    ]), $condominium);
});

it('da lo necesario para armar el formulario, y con eso se registra', function () {
    ($this->in)(function () {
        AccessPoint::query()->create(['name' => 'Cerrado', 'is_active' => false]);
        Unit::factory()->create(['code' => 'Z-900', 'is_active' => false]);
    });

    $setup = ($this->api)('GET', 'setup')->assertOk()
        ->assertJsonPath('data.access_points', [['id' => $this->point->id, 'name' => 'General']])
        ->assertJsonPath('data.units', [['id' => $this->unit->id, 'code' => 'A-101', 'resident' => null]])
        ->assertJsonPath('data.visit_types.*.value', ['person', 'delivery', 'provider'])
        ->json('data');

    ($this->api)('POST', 'visits', [
        'client_uuid' => (string) Str::uuid7(), 'document' => '1', 'type' => $setup['visit_types'][1]['value'],
        'unit_id' => $setup['units'][0]['id'], 'access_point_id' => $setup['access_points'][0]['id'],
    ])->assertCreated();
});

it('registra un ingreso con la hora del servidor', function () {
    $entry = ($this->entry)(['document' => ' 51 23456 ', 'name' => 'Carlos', 'plate' => '2333 ckt', 'unit_id' => $this->unit->id]);

    ($this->api)('POST', 'visits', $entry)->assertCreated()
        ->assertJsonPath('data.client_uuid', $entry['client_uuid'])
        ->assertJsonPath('data.document', '5123456')
        ->assertJsonPath('data.plate', '2333CKT')
        ->assertJsonPath('data.unit_id', $this->unit->id)
        ->assertJsonPath('data.entered_at', now()->toIso8601String())
        ->assertJsonPath('data.exited_at', null)
        ->assertJsonPath('data.restriction', null);

    expect(($this->in)(fn () => Visit::query()->sole()->registered_by))->toBe($this->guard->id);
});

it('un client_uuid repetido devuelve la visita existente', function () {
    $entry = ($this->entry)();
    $id = ($this->api)('POST', 'visits', $entry)->assertCreated()->json('data.id');

    $this->travel(5)->minutes();
    ($this->api)('POST', 'visits', [...$entry, 'document' => '999'])->assertOk()
        ->assertJsonPath('data.id', $id)->assertJsonPath('data.document', '5123456');

    expect(($this->in)(fn () => Visit::query()->count()))->toBe(1);
});

it('valida como la web, con el formato de error de la API', function () {
    ($this->api)('POST', 'visits', ($this->entry)(['document' => '']))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonPath('error.fields.document.0', 'Anotá el CI o el nombre.');

    $foreign = ($this->in)(fn () => AccessPoint::query()->sole(), $this->b);
    ($this->api)('POST', 'visits', ($this->entry)(['access_point_id' => $foreign->id]))->assertStatus(422);
});

it('un restringido se registra igual, con el motivo', function () {
    ($this->in)(fn () => RestrictedPerson::query()->create(['document' => '5123456', 'name' => 'Ricardo', 'reason' => 'Daños']));

    ($this->api)('POST', 'visits', ($this->entry)())->assertCreated()
        ->assertJsonPath('data.restriction', ['name' => 'Ricardo', 'reason' => 'Daños']);
});

it('registra una salida, y repetirla no cambia la hora', function () {
    $visit = ($this->visit)();
    $at = now()->toIso8601String();

    ($this->api)('POST', "visits/{$visit->id}/exit")->assertOk()->assertJsonPath('data.exited_at', $at);
    $this->travel(5)->minutes();
    ($this->api)('POST', "visits/{$visit->id}/exit")->assertOk()->assertJsonPath('data.exited_at', $at);

    expect($visit->fresh()?->exited_by)->toBe($this->guard->id);
});

it('registra varias salidas juntas', function () {
    [$one, $two, $stays] = [($this->visit)(), ($this->visit)(), ($this->visit)()];

    ($this->api)('POST', 'visits/exit-batch', ['visit_ids' => [$two->id, $one->id]])->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $one->id)
        ->assertJsonPath('data.1.exited_at', now()->toIso8601String());
    expect($stays->fresh()?->exited_at)->toBeNull();
});

it('no toca visitas de otro condominio', function () {
    [$own, $foreign] = [($this->visit)(), ($this->visit)($this->b)];

    ($this->api)('POST', "visits/{$foreign->id}/exit")->assertNotFound();
    ($this->api)('POST', 'visits/exit-batch', ['visit_ids' => [$own->id, $foreign->id]])->assertStatus(422);
    ($this->api)('GET', 'restricted', condominium: $this->b)->assertForbidden();

    expect($own->fresh()?->exited_at)->toBeNull()->and($foreign->fresh()?->exited_at)->toBeNull();
});

it('da los restringidos activos del condominio', function () {
    $person = fn (array $data) => RestrictedPerson::query()->create(['reason' => 'Daños', ...$data]);
    ($this->in)(function () use ($person) {
        $person(['document' => '200', 'unit_id' => $this->unit->id]);
        $person(['document' => '100', 'name' => 'Ricardo']);
        $person(['document' => '300', 'is_active' => false]);
    });
    ($this->in)(fn () => $person(['document' => '400']), $this->b);

    ($this->api)('GET', 'restricted')->assertOk()
        ->assertJsonPath('data.*.document', ['100', '200'])
        ->assertJsonPath('data.*.unit_id', [null, $this->unit->id])
        ->assertJsonPath('data.0.reason', 'Daños');
});

it('es solo para quien registra ingresos', function (CondominiumRole $role, bool $allowed) {
    $user = ($this->member)($role);
    $visit = ($this->visit)();

    ($this->api)('GET', 'setup', user: $user)->assertStatus($allowed ? 200 : 403);
    ($this->api)('GET', 'restricted', user: $user)->assertStatus($allowed ? 200 : 403);
    ($this->api)('POST', 'visits', ($this->entry)(), $user)->assertStatus($allowed ? 201 : 403);
    ($this->api)('POST', "visits/{$visit->id}/exit", user: $user)->assertStatus($allowed ? 200 : 403);
    ($this->api)('POST', 'visits/exit-batch', ['visit_ids' => [$visit->id]], $user)->assertStatus($allowed ? 200 : 403);
})->with([
    'administración' => [CondominiumRole::Admin, true],
    'directorio' => [CondominiumRole::Board, false],
    'propietario' => [CondominiumRole::Owner, false],
]);

it('pide token', function () {
    $this->postJson('/api/v1/guard/visits', [])->assertUnauthorized();
});
