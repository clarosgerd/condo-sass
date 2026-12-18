<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\Visit;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Str;

/*
 * L2 (ACC-05): sugerencias por CI con visitantes anteriores.
 */

beforeEach(function () {
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create();
    app(EnsureDefaultAccessPoint::class)->handle($this->condominium->id);
    $this->in = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);
    $this->unit = ($this->in)(fn () => Unit::factory()->create(['code' => 'A-101']));

    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };

    $this->visit = fn (array $data, int $condominiumId = 0) => $this->tenant->run($condominiumId ?: $this->condominium->id, fn () => Visit::query()->create([
        'client_uuid' => (string) Str::uuid7(), 'type' => 'person', 'entered_at' => now(),
        'access_point_id' => AccessPoint::query()->sole()->id, ...$data,
    ]));
});

it('sugiere la última visita de cada CI que empieza con lo escrito, la exacta primero', function () {
    ($this->visit)(['document' => '5123456', 'name' => 'Carlos M.', 'entered_at' => now()->subDays(5)]);
    ($this->visit)(['document' => '5123456', 'name' => 'Carlos Méndez', 'plate' => '2333CKT', 'type' => 'provider', 'unit_id' => $this->unit->id, 'entered_at' => now()->subDay()]);
    ($this->visit)(['document' => '51234', 'name' => 'Otra persona', 'entered_at' => now()->subDays(3)]);
    ($this->visit)(['document' => '5129999', 'name' => 'No coincide', 'entered_at' => now()]);
    ($this->visit)(['document' => null, 'name' => 'Sin CI', 'entered_at' => now()]);

    $response = ($this->as)(CondominiumRole::Guard)->getJson('/condominio/porteria/sugerencias?ci=5123%2045')->assertOk();

    expect($response->json('suggestions'))->toHaveCount(1)
        ->and($response->json('suggestions.0'))->toMatchArray([
            'document' => '5123456', 'name' => 'Carlos Méndez', 'plate' => '2333CKT', 'type' => 'provider', 'unit_id' => $this->unit->id,
        ]);

    $both = ($this->as)(CondominiumRole::Guard)->getJson('/condominio/porteria/sugerencias?ci=51234')->json('suggestions');
    expect(array_column($both, 'document'))->toBe(['51234', '5123456']);
});

it('no busca con menos de tres caracteres ni trata % y _ como comodines', function () {
    ($this->visit)(['document' => '5123456', 'name' => 'Carlos']);
    $guard = ($this->as)(CondominiumRole::Guard);

    expect($guard->getJson('/condominio/porteria/sugerencias?ci=51')->json('suggestions'))->toBe([])
        ->and($guard->getJson('/condominio/porteria/sugerencias?ci=%25%25%25')->json('suggestions'))->toBe([])
        ->and($guard->getJson('/condominio/porteria/sugerencias?ci=5_2')->json('suggestions'))->toBe([]);
});

it('solo busca en el condominio activo', function () {
    $other = Condominium::factory()->create();
    app(EnsureDefaultAccessPoint::class)->handle($other->id);
    ($this->visit)(['document' => '7777777', 'name' => 'De otro condominio'], $other->id);

    expect(($this->as)(CondominiumRole::Guard)->getJson('/condominio/porteria/sugerencias?ci=777')->json('suggestions'))->toBe([]);
});

it('solo quien registra ingresos ve las sugerencias', function (CondominiumRole $role, int $status) {
    ($this->as)($role)->getJson('/condominio/porteria/sugerencias?ci=512')->assertStatus($status);
})->with([
    'guardia' => [CondominiumRole::Guard, 200],
    'administración' => [CondominiumRole::Admin, 200],
    'directorio' => [CondominiumRole::Board, 403],
    'propietario' => [CondominiumRole::Owner, 403],
]);
