<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Actions\RemoveResident;
use App\Modules\Tenancy\Actions\SuspendOrganization;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

/*
 * D4: la API trabaja en el condominio de X-Condominium-Id y solo si el token tiene membresía ahí.
 */

beforeEach(function () {
    $this->tenant = app(TenantContext::class);
    [$this->a, $this->b] = Condominium::factory()->count(2)->create();
    $this->ana = User::factory()->create(['email' => 'ana@ejemplo.bo']);

    // Ana vive en A-101 de A y en B-1 de B.
    $this->tenant->run($this->a->id, function () {
        $unit = Unit::factory()->create(['code' => 'A-101']);
        app(AddResident::class)->handle($unit, ['name' => 'Ana', 'email' => 'ana@ejemplo.bo', 'relation' => 'owner', 'is_primary' => true]);
        $other = Unit::factory()->create(['code' => 'A-102']);
        app(AddResident::class)->handle($other, ['name' => 'Luis', 'email' => 'luis@ejemplo.bo', 'relation' => 'tenant']);
    });
    $this->tenant->run($this->b->id, function () {
        $unit = Unit::factory()->create(['code' => 'B-1']);
        app(AddResident::class)->handle($unit, ['name' => 'Ana', 'email' => 'ana@ejemplo.bo', 'relation' => 'tenant']);
    });

    $this->token = $this->ana->createToken('iPhone')->plainTextToken;
});

function inCondominium(int|string|null $id, string $uri = '/api/v1/units'): TestResponse
{
    $headers = $id === null ? [] : ['X-Condominium-Id' => (string) $id];
    app('auth')->forgetGuards();

    return test()->withToken(test()->token)->getJson($uri, $headers);
}

it('lista solo las viviendas del usuario en el condominio del encabezado', function () {
    inCondominium($this->a->id)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 'A-101')
        ->assertJsonPath('data.0.relation.value', 'owner')
        ->assertJsonPath('data.0.is_primary', true)
        ->assertJsonPath('meta.next_cursor', null);

    inCondominium($this->b->id)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 'B-1')
        ->assertJsonPath('data.0.relation.label', 'Inquilino');
});

it('responde 403 si falta el encabezado o no es un id', function (?string $header) {
    inCondominium($header)
        ->assertForbidden()
        ->assertJsonPath('error.code', 'forbidden');
})->with([
    'sin encabezado' => [null],
    'vacío' => [''],
    'texto' => ['abc'],
    'negativo' => ['-1'],
    'decimal' => ['1.5'],
]);

it('responde 403 en un condominio sin membresía, aunque exista', function () {
    $other = Condominium::factory()->create();

    inCondominium($other->id)->assertForbidden()->assertJsonPath('error.message', 'No tenés acceso a ese condominio.');
    inCondominium(999999)->assertForbidden();
});

it('responde 403 si la membresía está inactiva o la administradora suspendida', function () {
    Membership::query()->where('user_id', $this->ana->id)->where('condominium_id', $this->b->id)->update(['status' => Membership::STATUS_INACTIVE]);
    inCondominium($this->b->id)->assertForbidden();

    app(SuspendOrganization::class)->handle($this->a->organization);
    inCondominium($this->a->id)->assertForbidden();
});

it('quien deja de ser residente pierde el acceso por la API', function () {
    $resident = $this->tenant->run($this->b->id, fn () => UnitResident::query()->where('user_id', $this->ana->id)->sole());
    $this->tenant->run($this->b->id, fn () => app(RemoveResident::class)->handle($resident));

    inCondominium($this->b->id)->assertForbidden();
    inCondominium($this->a->id)->assertOk();
});

it('el personal sin vivienda entra y recibe una lista vacía', function () {
    $guard = User::factory()->create();
    app(AddMember::class)->handle($this->a, $guard, CondominiumRole::Guard);
    $this->token = $guard->createToken('Portería')->plainTextToken;

    inCondominium($this->a->id)->assertOk()->assertJsonCount(0, 'data');
    inCondominium($this->b->id)->assertForbidden();
});

it('pagina por cursor', function () {
    $this->tenant->run($this->a->id, function () {
        foreach (['A-201', 'A-202'] as $code) {
            $unit = Unit::factory()->create(['code' => $code]);
            app(AddResident::class)->handle($unit, ['name' => 'Ana', 'email' => 'ana@ejemplo.bo', 'relation' => 'family']);
        }
    });

    $first = inCondominium($this->a->id, '/api/v1/units?limit=2')->assertOk()->assertJsonCount(2, 'data');
    $cursor = $first->json('meta.next_cursor');
    expect($cursor)->toBeString();

    inCondominium($this->a->id, "/api/v1/units?limit=2&cursor={$cursor}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 'A-202')
        ->assertJsonPath('meta.next_cursor', null);
});

it('sin token es 401 antes que 403', function () {
    $this->getJson('/api/v1/units', ['X-Condominium-Id' => (string) $this->a->id])
        ->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
});

it('los modelos de la ruta se resuelven en el condominio del encabezado y el contexto no queda puesto', function () {
    Route::middleware(['api', 'auth:sanctum', 'condominium.api'])
        ->get('/api/v1/_unit-probe/{unit}', fn (Unit $unit) => ['code' => $unit->code]);

    $unitA = $this->tenant->run($this->a->id, fn () => Unit::query()->where('code', 'A-101')->sole());
    $unitB = $this->tenant->run($this->b->id, fn () => Unit::query()->where('code', 'B-1')->sole());

    inCondominium($this->a->id, "/api/v1/_unit-probe/{$unitA->id}")->assertOk()->assertJson(['code' => 'A-101']);
    inCondominium($this->a->id, "/api/v1/_unit-probe/{$unitB->id}")->assertNotFound()->assertJsonPath('error.code', 'not_found');
    inCondominium($this->b->id, "/api/v1/_unit-probe/{$unitB->id}")->assertOk()->assertJson(['code' => 'B-1']);

    expect($this->tenant->has())->toBeFalse();
});
