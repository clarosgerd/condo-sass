<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
 * M4: "terminado cuando" de la fase 2A-1 (12-fase-2a1-backlog.md): portería registra ingresos y
 * salidas sin el cuaderno, y la administración busca y exporta la bitácora. Todo por las rutas que
 * usa la gente, con un ingreso desde la API de la app.
 */

it('portería trabaja dos días sin cuaderno y la administración busca y exporta la bitácora', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-04 08:00', 'America/La_Paz'));
    $condominium = Condominium::factory()->create();
    app(EnsureDefaultAccessPoint::class)->handle($condominium->id);
    $unit = app(TenantContext::class)->run($condominium->id, fn () => Unit::factory()->create(['code' => 'A-101']));
    [$admin, $guard] = User::factory()->count(2)->create();
    app(AddMember::class)->handle($condominium, $admin, CondominiumRole::Admin);
    app(AddMember::class)->handle($condominium, $guard, CondominiumRole::Guard);
    $token = $guard->createToken('Android')->plainTextToken;

    $as = fn (User $user) => $this->actingAs($user, 'web')->withSession([ResolveCondominium::SESSION_KEY => $condominium->id]);
    $props = fn (TestResponse $response): array => $response->assertOk()->viewData('page')['props'];
    $gate = fn () => $props($as($guard)->get('/condominio/porteria'));
    $enter = fn (array $data) => $as($guard)->post('/condominio/porteria/ingresos', [
        'client_uuid' => $gate()['client_uuid'], 'type' => 'person', 'access_point_id' => $gate()['points'][0]['value'], ...$data,
    ])->assertSessionHasNoErrors();

    // La administración prepara: un punto más y una persona restringida.
    $as($admin)->post('/condominio/porteria/puntos-de-acceso', ['name' => 'Vehicular'])->assertSessionHasNoErrors();
    $as($admin)->post('/condominio/porteria/restringidos', ['document' => '4455667', 'reason' => 'Daños en áreas comunes'])->assertSessionHasNoErrors();

    // Lunes: entran tres por la web y uno desde la app.
    $this->travelTo(CarbonImmutable::parse('2027-01-04 09:00', 'America/La_Paz'));
    $enter(['document' => '6901234', 'name' => 'Jardinería El Bosque', 'type' => 'provider', 'plate' => '2333 CKT', 'unit_id' => $unit->id]);
    $enter(['document' => '5123456', 'name' => 'Carlos Méndez', 'unit_id' => $unit->id]);
    $enter(['document' => '4455667'])->assertInertiaFlash('toast.type', 'warning');
    app('auth')->forgetGuards();
    $this->withToken($token)->postJson('/api/v1/guard/visits', [
        'client_uuid' => (string) Str::uuid7(), 'type' => 'delivery', 'name' => 'Pedidos Ya', 'access_point_id' => $gate()['points'][0]['value'],
    ], ['X-Condominium-Id' => (string) $condominium->id])->assertCreated();
    $this->flushHeaders();
    app('auth')->forgetGuards();

    expect($gate()['inside_total'])->toBe(4);

    // Salen tres juntos; Carlos se queda y el guardia anota algo.
    $this->travelTo(CarbonImmutable::parse('2027-01-04 18:30', 'America/La_Paz'));
    $inside = collect($gate()['inside']);
    $carlos = $inside->firstWhere('document', '5123456')['id'];
    $as($guard)->post('/condominio/porteria/salidas', ['visit_ids' => $inside->pluck('id')->reject(fn (int $id) => $id === $carlos)->values()->all()])
        ->assertInertiaFlash('toast.message', '3 salidas registradas.');
    $as($guard)->put("/condominio/porteria/visitas/{$carlos}/observaciones", ['notes' => 'Se queda a dormir'])->assertSessionHasNoErrors();

    // Martes: Carlos sigue adentro, marcado como de otro día, y sale. El jardinero vuelve y se lo sugiere.
    $this->travelTo(CarbonImmutable::parse('2027-01-05 07:45', 'America/La_Paz'));
    expect($gate()['inside'])->toHaveCount(1)
        ->and($gate()['inside'][0]['entered_today'])->toBeFalse()
        ->and($gate()['exited_today'])->toBe([]);
    $as($guard)->post('/condominio/porteria/salidas', ['visit_ids' => [$carlos]])->assertSessionHasNoErrors();

    $suggestion = $as($guard)->getJson('/condominio/porteria/sugerencias?ci=690')->assertOk()->json('suggestions.0');
    expect($suggestion['plate'])->toBe('2333CKT')->and($suggestion['unit_id'])->toBe($unit->id);
    $enter(['document' => $suggestion['document'], 'name' => $suggestion['name'], 'type' => $suggestion['type'], 'plate' => $suggestion['plate'], 'unit_id' => $suggestion['unit_id']]);
    expect($gate()['inside_total'])->toBe(1);

    // La administración busca en la bitácora y exporta lo mismo que ve.
    $log = fn (string $query) => $props($as($admin)->get('/condominio/porteria/bitacora?'.$query))['visits']['data'];
    expect($log(''))->toHaveCount(5)
        ->and(collect($log(''))->where('restricted', true)->pluck('document')->all())->toBe(['4455667'])
        ->and($log('q=dormir'))->toHaveCount(1)
        ->and($log('from=2027-01-04&to=2027-01-04&plate=2333'))->toHaveCount(1);

    $file = $as($admin)->get('/condominio/exportaciones/nueva/access.visits?format=xlsx&plate=2333')->assertOk();
    $rows = IOFactory::load($file->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false);
    expect(array_filter(array_column(array_slice($rows, 5), 2)))->toBe(['6901234', '6901234']);
});
