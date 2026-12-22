<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Actions\CreateVisitInvitation;
use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\AuthorizedVisitor;
use App\Modules\Access\Models\RestrictedPerson;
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
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Z2 (ACC-14, ACC-15): el paquete que portería guarda para trabajar sin conexión.
 */

beforeEach(function () {
    // Sábado 19/12/2026, 10:00 en La Paz.
    $this->travelTo(CarbonImmutable::parse('2026-12-19 14:00:00', 'UTC'));

    $this->tenant = app(TenantContext::class);
    [$this->a, $this->b] = Condominium::factory()->count(2)->create(['timezone' => 'America/La_Paz']);
    app(EnsureDefaultAccessPoint::class)->handle($this->a->id);
    app(EnsureDefaultAccessPoint::class)->handle($this->b->id);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => $this->tenant->run(($condominium ?? $this->a)->id, $callback);
    $this->point = ($this->in)(fn () => AccessPoint::query()->sole());
    $this->unit = ($this->in)(fn () => Unit::factory()->create(['code' => 'A-101']));
    $this->other = ($this->in)(fn () => Unit::factory()->create(['code' => 'B-202']));
    $this->rosa = User::factory()->create(['email' => 'rosa@demo.test', 'name' => 'Rosa']);
    $this->pedro = User::factory()->create(['email' => 'pedro@demo.test', 'name' => 'Pedro']);
    ($this->in)(function () {
        app(AddResident::class)->handle($this->unit, ['name' => 'Rosa', 'email' => 'rosa@demo.test', 'relation' => 'owner']);
        app(AddResident::class)->handle($this->other, ['name' => 'Pedro', 'email' => 'pedro@demo.test', 'relation' => 'owner']);
    });

    $this->guard = User::factory()->create();
    app(AddMember::class)->handle($this->a, $this->guard, CondominiumRole::Guard);
    $this->web = fn (?User $user = null) => $this->actingAs($user ?? $this->guard)
        ->withSession([ResolveCondominium::SESSION_KEY => $this->a->id])
        ->getJson('/condominio/porteria/paquete');
    $this->invite = fn (array $overrides = []) => ($this->in)(fn () => app(CreateVisitInvitation::class)->handle([
        'unit_id' => $this->unit->id, 'type' => 'person', 'name' => 'Lucía Fernández', 'document' => null, 'plate' => null,
        'valid_from' => CarbonImmutable::now()->subHour(), 'valid_until' => CarbonImmutable::now()->addHours(5), 'max_uses' => 1, 'instructions' => null,
        ...$overrides,
    ], $this->rosa->id));
    $this->visit = fn (array $data = []) => ($this->in)(fn () => Visit::query()->create([
        'client_uuid' => (string) Str::uuid7(), 'document' => '777', 'entered_at' => now()->subHour(), 'access_point_id' => $this->point->id, ...$data,
    ]));
});

it('trae lo necesario para registrar sin conexión, y nada que ya no sirva', function () {
    ($this->in)(function () {
        AccessPoint::query()->create(['name' => 'Cerrado', 'is_active' => false]);
        RestrictedPerson::query()->create(['document' => '999', 'name' => 'Ricardo', 'reason' => 'Daños', 'unit_id' => $this->unit->id]);
        RestrictedPerson::query()->create(['document' => '888', 'name' => 'Levantada', 'reason' => 'x', 'is_active' => false]);
        $frequent = ['type' => 'domestic', 'days' => [1, 3, 5], 'starts_at' => '08:00', 'ends_at' => '17:00'];
        AuthorizedVisitor::query()->create([...$frequent, 'unit_id' => $this->unit->id, 'host_id' => $this->rosa->id, 'name' => 'Juana', 'document' => '3344556']);
        AuthorizedVisitor::query()->create([...$frequent, 'unit_id' => $this->unit->id, 'host_id' => $this->rosa->id, 'name' => 'Pausada', 'document' => '3344557', 'is_active' => false]);
        AuthorizedVisitor::query()->create([...$frequent, 'unit_id' => $this->other->id, 'host_id' => $this->pedro->id, 'name' => 'De Pedro', 'document' => '3344558']);
        AuthorizedVisitor::query()->create(['unit_id' => $this->other->id, 'host_id' => $this->guard->id, 'by_administration' => true, 'type' => 'frequent', 'name' => 'Jardinero', 'document' => '3344559', 'days' => [6]]);
        // Pedro se mudó: lo que cargó él ya no vale; lo de la administración, sí.
        UnitResident::query()->where('user_id', $this->pedro->id)->update(['until' => '2026-12-18']);
    });
    $today = ($this->invite)();
    ($this->invite)(['name' => 'Mañana', 'valid_from' => CarbonImmutable::now()->addDay(), 'valid_until' => CarbonImmutable::now()->addDays(2)]);
    $inside = ($this->visit)(['name' => 'Carlos', 'unit_id' => $this->unit->id]);
    ($this->visit)(['exited_at' => now()]);

    $data = ($this->web)()->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.condominium.timezone', 'America/La_Paz')
        ->assertJsonPath('data.generated_at', '2026-12-19T14:00:00+00:00')
        ->assertJsonPath('data.expires_at', '2026-12-20T03:59:59+00:00')
        ->assertJsonPath('data.access_points', [['id' => $this->point->id, 'name' => 'General']])
        ->assertJsonPath('data.units.*.code', ['A-101', 'B-202'])
        ->assertJsonPath('data.visit_types.*.value', ['person', 'delivery', 'provider'])
        ->assertJsonPath('data.restricted.*.document', ['999'])
        ->assertJsonPath('data.restricted.0.unit_id', $this->unit->id)
        ->assertJsonPath('data.frequent.*.name', ['Juana', 'Pausada', 'Jardinero'])
        ->assertJsonPath('data.frequent.0.days', [1, 3, 5])
        ->assertJsonPath('data.frequent.0.starts_at', '08:00')
        ->assertJsonPath('data.frequent.0.type_label', 'Personal doméstico')
        ->assertJsonPath('data.frequent.0.schedule', 'Lun, Mié, Vie · 08:00 a 17:00')
        ->assertJsonPath('data.frequent.1.is_active', false)
        ->assertJsonPath('data.frequent.2.starts_at', null)
        ->assertJsonPath('data.invitations.*.name', ['Lucía Fernández'])
        ->assertJsonPath('data.inside.*.client_uuid', [$inside->client_uuid])
        ->assertJsonPath('data.inside.0.name', 'Carlos')
        ->json('data');

    // El teléfono reconoce el QR por el hash del token, sin guardarlo.
    expect($data['invitations'][0]['token_hash'])->toBe(hash('sha256', $today->token()))
        ->and(json_encode($data))->not->toContain($today->token());
});

it('es solo para quien registra y solo del condominio activo', function () {
    ($this->in)(fn () => RestrictedPerson::query()->create(['document' => '111', 'name' => 'Ajena', 'reason' => 'x']), $this->b);

    ($this->web)()->assertOk()->assertJsonPath('data.restricted', [])->assertJsonPath('data.condominium.id', $this->a->id);
    ($this->web)($this->rosa)->assertForbidden();

    app('auth')->forgetGuards();
    $token = $this->guard->createToken('Android')->plainTextToken;
    $this->withToken($token)->getJson('/api/v1/guard/offline', ['X-Condominium-Id' => (string) $this->a->id])
        ->assertOk()->assertJsonPath('data.access_points.0.id', $this->point->id);
});

it('la portería trae el client_uuid de quienes están adentro, para la salida sin conexión (Z3)', function () {
    $inside = ($this->visit)(['name' => 'Carlos']);

    $this->actingAs($this->guard)->withSession([ResolveCondominium::SESSION_KEY => $this->a->id])
        ->get('/condominio/porteria')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('inside.0.client_uuid', $inside->client_uuid));
});
