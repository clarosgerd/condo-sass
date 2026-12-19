<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Actions\CreateVisitInvitation;
use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\AuthorizedVisitor;
use App\Modules\Access\Models\Visit;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

/*
 * Q2 (ACC-12): qué visitas ve cada residente, en "Mis visitas" y en la API.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 10:00', 'America/La_Paz')->utc());
    [$this->a, $this->b] = Condominium::factory()->count(2)->create(['timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => app(TenantContext::class)->run(($condominium ?? $this->a)->id, $callback);

    foreach ([$this->a, $this->b] as $condominium) {
        app(EnsureDefaultAccessPoint::class)->handle($condominium->id);
    }

    $this->unit = ($this->in)(fn () => Unit::factory()->create(['code' => 'A-101']));
    $this->resident = function (string $name, string $relation = 'owner', ?string $since = '2026-01-01', ?Unit $unit = null, ?Condominium $condominium = null) {
        $user = User::query()->where('name', $name)->first() ?? User::factory()->create(['name' => $name, 'email' => Str::lower($name).'@demo.test']);
        ($this->in)(fn () => app(AddResident::class)->handle($unit ?? $this->unit, ['name' => $name, 'email' => $user->email, 'relation' => $relation, 'since' => $since]), $condominium);

        return $user;
    };
    $this->visit = fn (string $name, array $data = [], ?Condominium $condominium = null) => ($this->in)(fn () => Visit::query()->create([
        'client_uuid' => (string) Str::uuid7(), 'name' => $name, 'document' => '6543210', 'plate' => '1234ABC', 'notes' => 'Nota interna',
        'unit_id' => $this->unit->id, 'access_point_id' => AccessPoint::query()->value('id'), 'entered_at' => now()->subHour(), ...$data,
    ]), $condominium);
    $this->invite = fn (User $host, bool $byAdministration = false) => ($this->in)(fn () => app(CreateVisitInvitation::class)->handle([
        'unit_id' => $this->unit->id, 'type' => 'person', 'name' => 'Invitada', 'document' => null, 'plate' => null,
        'valid_from' => CarbonImmutable::now()->subHour(), 'valid_until' => CarbonImmutable::now()->addHours(3), 'max_uses' => 1, 'instructions' => null,
    ], $host->id, $byAdministration))->id;
    $this->frequent = fn (User $host, bool $byAdministration = false) => ($this->in)(fn () => AuthorizedVisitor::query()->create([
        'unit_id' => $this->unit->id, 'host_id' => $host->id, 'type' => 'domestic', 'name' => 'Juana', 'document' => (string) random_int(1000000, 9999999), 'days' => [1], 'by_administration' => $byAdministration,
    ]))->id;

    $this->api = function (User $user, string $query = '', ?Condominium $condominium = null): TestResponse {
        app('auth')->forgetGuards();

        return $this->withToken($user->createToken('Android')->plainTextToken)
            ->getJson('/api/v1/visits'.$query, ['X-Condominium-Id' => (string) ($condominium ?? $this->a)->id]);
    };
    $this->names = fn (User $user) => ($this->api)($user)->assertOk()->json('data.*.name');
});

it('ve las de su vivienda, de la más nueva a la más vieja, y nunca el CI, la placa ni las observaciones', function () {
    $rosa = ($this->resident)('Rosa');
    ($this->visit)('Ayer', ['entered_at' => now()->subDay(), 'exited_at' => now()->subHours(20)]);
    ($this->visit)('Hoy', ['off_schedule' => true, 'authorized_visitor_id' => ($this->frequent)($rosa)]);
    ($this->visit)('De otra', ['unit_id' => ($this->in)(fn () => Unit::factory()->create())->id]);
    ($this->visit)('Sin vivienda', ['unit_id' => null]);

    $response = ($this->api)($rosa)->assertOk()
        ->assertJsonPath('data.0.name', 'Hoy')
        ->assertJsonPath('data.0.exited_at', null)
        ->assertJsonPath('data.0.off_schedule', true)
        ->assertJsonPath('data.0.access_point', 'General')
        ->assertJsonPath('data.1.name', 'Ayer')
        ->assertJsonCount(2, 'data');
    expect($response->getContent())->not->toContain('6543210')->not->toContain('1234ABC')->not->toContain('Nota interna');
});

it('"Mis visitas" muestra las últimas y su pantalla, todas por páginas', function () {
    $rosa = ($this->resident)('Rosa');
    foreach (range(1, 27) as $number) {
        ($this->visit)("Visita {$number}", ['entered_at' => now()->subMinutes(100 - $number)]);
    }
    $this->actingAs($rosa)->withSession([ResolveCondominium::SESSION_KEY => $this->a->id]);

    $page = $this->get('/condominio/mis-visitas')->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->has('entries', 5)->where('entries.0.name', 'Visita 27')->where('entries.0.unit', 'A-101'));
    expect($page->getContent())->not->toContain('6543210')->not->toContain('1234ABC');

    $this->get('/condominio/mis-visitas/ingresos')->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('condominium/access/invitations/entries')->has('visits', 25)->where('prev_page_url', null));
    $this->get('/condominio/mis-visitas/ingresos?page=2')->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->has('visits', 2)->where('visits.1.name', 'Visita 1')->where('next_page_url', null));
});

it('lo que invitó o cargó otra persona de la vivienda lo ve solo ella', function () {
    $rosa = ($this->resident)('Rosa');
    $mateo = ($this->resident)('Mateo', 'family');
    ($this->visit)('Invitada de Mateo', ['visit_invitation_id' => ($this->invite)($mateo)]);
    ($this->visit)('Frecuente de Mateo', ['authorized_visitor_id' => ($this->frequent)($mateo)]);
    ($this->visit)('Invitada de la administración', ['visit_invitation_id' => ($this->invite)($mateo, true)]);
    ($this->visit)('Frecuente de la administración', ['authorized_visitor_id' => ($this->frequent)($mateo, true)]);

    expect(($this->names)($rosa))->toEqualCanonicalizing(['Invitada de la administración', 'Frecuente de la administración'])
        ->and(($this->names)($mateo))->toHaveCount(4);
});

it('no ve las de quien vivió antes en la vivienda', function () {
    ($this->visit)('Del anterior', ['entered_at' => CarbonImmutable::parse('2026-12-09 23:59', 'America/La_Paz')->utc()]);
    ($this->visit)('Propia', ['entered_at' => CarbonImmutable::parse('2026-12-10 00:01', 'America/La_Paz')->utc()]);

    expect(($this->names)(($this->resident)('Rosa', since: '2026-12-10')))->toBe(['Propia']);

    // Sin fecha "desde": desde el día en que se la cargó.
    $sinFecha = ($this->resident)('Eva', 'family', null);
    ($this->visit)('De hoy');
    expect(($this->names)($sinFecha))->toBe(['De hoy']);
});

it('el propietario no ve las visitas de su inquilino, ni cuando el inquilino se va', function () {
    $rosa = ($this->resident)('Rosa');
    $beto = ($this->resident)('Beto', 'tenant', '2026-12-01');
    ($this->visit)('Antes del alquiler', ['entered_at' => now()->subMonths(2)]);
    ($this->visit)('Del inquilino', ['entered_at' => now()->subDays(5)]);
    ($this->visit)('Invitada de Rosa', ['entered_at' => now()->subDays(3), 'visit_invitation_id' => ($this->invite)($rosa)]);

    expect(($this->names)($rosa))->toBe(['Invitada de Rosa'])
        ->and(($this->names)($beto))->toBe(['Del inquilino']);

    ($this->in)(fn () => UnitResident::query()->where('user_id', $beto->id)->update(['until' => '2026-12-20']));
    ($this->visit)('Después del alquiler');
    expect(($this->names)($rosa))->toBe(['Después del alquiler', 'Invitada de Rosa']);
    ($this->api)($beto)->assertForbidden();
});

it('no mezcla condominios', function () {
    $rosa = ($this->resident)('Rosa');
    $other = ($this->in)(fn () => Unit::factory()->create(), $this->b);
    ($this->resident)('Rosa', 'owner', '2026-01-01', $other, $this->b);
    ($this->visit)('Del A');
    ($this->visit)('Del B', ['unit_id' => $other->id], $this->b);

    expect(($this->names)($rosa))->toBe(['Del A'])
        ->and(($this->api)($rosa, '', $this->b)->assertOk()->json('data.*.name'))->toBe(['Del B']);
});

it('pagina con cursor sin repetir ni saltear, aunque entren a la misma hora', function () {
    $rosa = ($this->resident)('Rosa');
    foreach (range(1, 5) as $number) {
        ($this->visit)("Visita {$number}");
    }

    $first = ($this->api)($rosa, '?limit=2')->assertOk();
    $second = ($this->api)($rosa, '?limit=2&cursor='.$first->json('meta.next_cursor'))->assertOk();
    $third = ($this->api)($rosa, '?limit=2&cursor='.$second->json('meta.next_cursor'))->assertOk();

    expect([...$first->json('data.*.name'), ...$second->json('data.*.name'), ...$third->json('data.*.name')])
        ->toBe(['Visita 5', 'Visita 4', 'Visita 3', 'Visita 2', 'Visita 1'])
        ->and($third->json('meta.next_cursor'))->toBeNull();
});

it('es solo para residentes', function () {
    $guard = User::factory()->create();
    app(AddMember::class)->handle($this->a, $guard, CondominiumRole::Guard);

    ($this->api)($guard)->assertForbidden();
    $this->actingAs($guard)->withSession([ResolveCondominium::SESSION_KEY => $this->a->id])
        ->get('/condominio/mis-visitas/ingresos')->assertForbidden();
});
