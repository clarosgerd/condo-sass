<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
use App\Modules\Access\Notifications\VisitEntered;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

/*
 * Q3: "terminado cuando" de la fase 2A-2 (13-fase-2a2-backlog.md): un residente invita desde su
 * teléfono, la visita llega con el QR, el guardia la registra sin escribir sus datos y el residente
 * recibe el aviso. Todo por las rutas que usa la gente; es el recorrido de docs/demo-invitaciones.md.
 */

it('una residente invita, la visita entra con el QR y la residente se entera', function () {
    Notification::fake();
    // Lunes.
    $this->travelTo(CarbonImmutable::parse('2027-01-04 15:00', 'America/La_Paz'));
    $condominium = Condominium::factory()->create(['name' => 'Torres del Sur', 'timezone' => 'America/La_Paz']);
    app(EnsureDefaultAccessPoint::class)->handle($condominium->id);
    [$rosa, $admin, $guard] = User::factory()->count(3)->create();
    $unit = app(TenantContext::class)->run($condominium->id, function () use ($rosa) {
        $unit = Unit::factory()->create(['code' => 'A-101']);
        app(AddResident::class)->handle($unit, ['name' => $rosa->name, 'email' => $rosa->email, 'relation' => 'owner']);

        return $unit;
    });
    app(AddMember::class)->handle($condominium, $admin, CondominiumRole::Admin);
    app(AddMember::class)->handle($condominium, $guard, CondominiumRole::Guard);

    $as = fn (User $user) => $this->actingAs($user, 'web')->withSession([ResolveCondominium::SESSION_KEY => $condominium->id]);
    $props = fn (TestResponse $response): array => $response->assertOk()->viewData('page')['props'];
    $gate = fn () => $props($as($guard)->get('/condominio/porteria'));
    $enter = fn (array $data) => $as($guard)->post('/condominio/porteria/ingresos', [
        'client_uuid' => $gate()['client_uuid'], 'type' => 'person', 'access_point_id' => $gate()['points'][0]['value'], ...$data,
    ]);

    // La residente invita con lo que propone el formulario.
    $mine = $props($as($rosa)->get('/condominio/mis-visitas'));
    $created = $as($rosa)->post('/condominio/mis-visitas', [
        'unit_id' => $mine['units'][0]['value'], 'type' => 'person', 'name' => 'Lucía Fernández', 'max_uses' => 1, ...$mine['defaults'],
    ])->assertSessionHasNoErrors();
    $share = $props($this->get($created->headers->get('Location')))['share'];

    // La visita abre el enlace sin cuenta.
    $this->app['auth']->guard('web')->logout();
    $public = $props($this->get($share['url']))['invitation'];
    expect($public['name'])->toBe('Lucía Fernández')->and($public['code'])->toBe($share['code']);

    // El guardia lee el QR: el formulario sale completo y solo suma el CI.
    $this->travel(2)->hours();
    $found = $as($guard)->postJson('/condominio/porteria/invitacion', ['invitation' => $share['url']])->assertOk()->json('invitation');
    $enter(['invitation' => $found['code'], 'name' => $found['name'], 'unit_id' => $found['unit_id'], 'document' => '6543210'])
        ->assertSessionHasNoErrors()->assertInertiaFlash('toast.message', 'Ingreso de Lucía Fernández registrado.');
    $enter(['invitation' => $found['code']])->assertSessionHasErrors('invitation');

    // A la residente le llega el aviso y la ve adentro, sin el CI.
    Notification::assertSentToTimes($rosa, VisitEntered::class, 1);
    Notification::assertSentTo($rosa, VisitEntered::class, fn (VisitEntered $notice) => $notice->name === 'Lucía Fernández'
        && $notice->unit === 'A-101' && $notice->enteredAt === '04/01/2027 17:00');
    $page = $as($rosa)->get('/condominio/mis-visitas');
    expect($props($page)['entries'][0])->toMatchArray(['name' => 'Lucía Fernández', 'unit' => 'A-101', 'exited_at' => null])
        ->and($page->getContent())->not->toContain('6543210');

    // También carga a quien viene los lunes hasta las 17: a las 17:30 portería la reconoce fuera de hora.
    $as($rosa)->post('/condominio/mis-visitas-frecuentes', [
        'unit_id' => $unit->id, 'type' => 'domestic', 'name' => 'Juana Choque', 'document' => '3344556', 'days' => [1], 'starts_at' => '08:00', 'ends_at' => '17:00',
    ])->assertSessionHasNoErrors();
    $this->travel(30)->minutes();
    expect($as($guard)->getJson('/condominio/porteria/sugerencias?ci=3344556')->assertOk()->json('frequent.0.status'))->toBe('off_schedule');
    $enter(['document' => '3344556', 'name' => 'Juana Choque', 'unit_id' => $unit->id])->assertSessionHasNoErrors();
    Notification::assertSentTo($rosa, VisitEntered::class, fn (VisitEntered $notice) => $notice->name === 'Juana Choque' && $notice->offSchedule);

    // Salen las dos, y la residente ve la hora.
    $this->travel(1)->hours();
    $as($guard)->post('/condominio/porteria/salidas', ['visit_ids' => collect($gate()['inside'])->pluck('id')->all()])->assertSessionHasNoErrors();
    $entries = $props($as($rosa)->get('/condominio/mis-visitas/ingresos'))['visits'];
    expect(array_column($entries, 'name'))->toBe(['Juana Choque', 'Lucía Fernández'])
        ->and(array_filter(array_column($entries, 'exited_at')))->toHaveCount(2);

    // La administración distingue en la bitácora la que entró con invitación.
    $log = $props($as($admin)->get('/condominio/porteria/bitacora?origin=invited'))['visits']['data'];
    expect(array_column($log, 'name'))->toBe(['Lucía Fernández']);
});
