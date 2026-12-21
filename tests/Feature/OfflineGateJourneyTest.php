<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Actions\CreateVisitInvitation;
use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\AuthorizedVisitor;
use App\Modules\Access\Models\RestrictedPerson;
use App\Modules\Access\Models\Visit;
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
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Z5: cierre de la fase 2B (17-fase-2b-backlog.md), del lado del servidor. Un turno sin internet:
 * portería baja el paquete con señal, registra sin conexión con lo que guardó (lo hace el teléfono) y al
 * volver la señal manda el lote. Lo mismo que muestra docs/demo-sin-conexion.md.
 */

beforeEach(function () {
    // Lunes 21/12/2026, 09:00 en La Paz.
    $this->travelTo(CarbonImmutable::parse('2026-12-21 13:00:00', 'UTC'));
    Notification::fake();

    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureDefaultAccessPoint::class)->handle($this->condominium->id);
    $this->in = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);
    $this->point = ($this->in)(fn () => AccessPoint::query()->sole());
    $this->unit = ($this->in)(fn () => Unit::factory()->create(['code' => 'A-101']));
    $this->rosa = User::factory()->create(['email' => 'rosa@demo.test', 'name' => 'Rosa']);
    ($this->in)(fn () => app(AddResident::class)->handle($this->unit, ['name' => 'Rosa', 'email' => 'rosa@demo.test', 'relation' => 'owner']));

    $this->guard = User::factory()->create(['name' => 'Gabriel']);
    app(AddMember::class)->handle($this->condominium, $this->guard, CondominiumRole::Guard);
    $this->admin = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $this->admin, CondominiumRole::Admin);
    $this->as = fn (User $user) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
});

it('un turno sin internet: baja el paquete, registra sin conexión y al volver la señal queda todo en la bitácora', function () {
    [$invitation, $inside] = ($this->in)(function () {
        RestrictedPerson::query()->create(['document' => '4455667', 'name' => 'Ricardo Saucedo', 'reason' => 'Daños']);
        AuthorizedVisitor::query()->create([
            'unit_id' => $this->unit->id, 'host_id' => $this->rosa->id, 'type' => 'domestic', 'name' => 'Juana Choque',
            'document' => '3344556', 'days' => [1, 3, 5], 'starts_at' => '08:00', 'ends_at' => '17:00',
        ]);

        return [
            app(CreateVisitInvitation::class)->handle([
                'unit_id' => $this->unit->id, 'type' => 'person', 'name' => 'Lucía Fernández', 'document' => null, 'plate' => null,
                'valid_from' => CarbonImmutable::now()->subHour(), 'valid_until' => CarbonImmutable::now()->addHours(8), 'max_uses' => 1, 'instructions' => null,
            ], $this->rosa->id),
            Visit::query()->create(['client_uuid' => (string) Str::uuid7(), 'name' => 'Técnico', 'entered_at' => now()->subHour(), 'access_point_id' => $this->point->id]),
        ];
    });

    // 1. Con señal, al abrir portería: el paquete y la copia de la página (con el client_uuid de quien está adentro).
    ($this->as)($this->guard)->get('/condominio/porteria')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('inside.0.client_uuid', $inside->client_uuid));
    $package = ($this->as)($this->guard)->getJson('/condominio/porteria/paquete')->assertOk()->json('data');
    expect(collect($package['invitations'])->pluck('code')->all())->toBe([$invitation->formattedCode()])
        ->and(collect($package['frequent'])->pluck('document')->all())->toBe(['3344556'])
        ->and(collect($package['restricted'])->pluck('document')->all())->toBe(['4455667']);

    // 2. Se corta la red: el teléfono registra con la hora de cada momento (la cola de Z3).
    $at = fn (string $time) => CarbonImmutable::parse('2026-12-21 '.$time, 'America/La_Paz')->toIso8601String();
    $entry = fn (array $data) => ['client_uuid' => (string) Str::uuid7(), 'type' => 'person', 'access_point_id' => $this->point->id, ...$data];
    $lucia = $entry(['invitation' => $invitation->formattedCode(), 'entered_at' => $at('08:10')]);
    $juana = $entry(['document' => '3344556', 'unit_id' => $this->unit->id, 'entered_at' => $at('08:20')]);
    $ricardo = $entry(['document' => '4455667', 'entered_at' => $at('08:30')]);
    $batch = [
        'visits' => [$lucia, $juana, $ricardo],
        'exits' => [
            ['client_uuid' => $inside->client_uuid, 'exited_at' => $at('08:40')],
            ['client_uuid' => $ricardo['client_uuid'], 'exited_at' => $at('08:45')],
        ],
    ];

    // 3. Vuelve la señal: se manda el lote.
    ($this->as)($this->guard)->postJson('/condominio/porteria/sincronizar', $batch)->assertOk()
        ->assertJsonPath('visits.*.status', ['created', 'created', 'created'])
        ->assertJsonPath('visits.0.warnings', [])
        ->assertJsonPath('visits.1.warnings', [])
        ->assertJsonPath('visits.2.warnings.0.code', 'restricted')
        ->assertJsonPath('exits.*.status', ['exited', 'exited']);

    // Un corte a mitad de camino hace que el teléfono reenvíe: no duplica.
    ($this->as)($this->guard)->postJson('/condominio/porteria/sincronizar', $batch)->assertOk()
        ->assertJsonPath('visits.*.status', ['duplicate', 'duplicate', 'duplicate'])
        ->assertJsonPath('exits.*.status', ['duplicate', 'duplicate']);

    ($this->in)(function () use ($lucia, $juana, $ricardo, $inside, $invitation) {
        $byUuid = fn (array $item) => Visit::query()->where('client_uuid', $item['client_uuid'])->sole();

        expect(Visit::query()->count())->toBe(4)
            ->and($byUuid($lucia)->visit_invitation_id)->toBe($invitation->id)
            ->and($byUuid($lucia)->name)->toBe('Lucía Fernández')
            ->and($byUuid($lucia)->entered_at->eq(CarbonImmutable::parse('2026-12-21 12:10:00', 'UTC')))->toBeTrue()
            ->and($byUuid($juana)->authorized_visitor_id)->not->toBeNull()
            ->and($byUuid($juana)->off_schedule)->toBeFalse()
            ->and($byUuid($ricardo)->restricted_person_id)->not->toBeNull()
            ->and($byUuid($ricardo)->exited_at->eq(CarbonImmutable::parse('2026-12-21 12:45:00', 'UTC')))->toBeTrue()
            ->and($inside->fresh()->device_exited_at)->not->toBeNull()
            ->and($invitation->fresh()->uses)->toBe(1);
    });

    // Los avisos al residente salen solo si el ingreso fue hace menos de 30 minutos: Ricardo (08:30) no
    // va a ninguna vivienda; Lucía y Juana entraron hace más de 30 minutos.
    Notification::assertNothingSent();

    // 4. La administración lo ve en la bitácora, con la hora en que pasó.
    ($this->as)($this->admin)->get('/condominio/porteria/bitacora?from=2026-12-21&to=2026-12-21')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('visits.total', 4));

    // 5. Otro teléfono, también sin señal, dejó entrar con la misma invitación: se guarda como visita común y avisa.
    ($this->as)($this->guard)->postJson('/condominio/porteria/sincronizar', ['visits' => [
        $entry(['invitation' => $invitation->formattedCode(), 'name' => 'Lucía Fernández', 'entered_at' => $at('08:55')]),
    ]])->assertOk()
        ->assertJsonPath('visits.0.status', 'created')
        ->assertJsonPath('visits.0.warnings.0.message', 'La invitación de Lucía Fernández ya se usó.');

    // Un ingreso reciente sí avisa al residente.
    ($this->as)($this->guard)->postJson('/condominio/porteria/sincronizar', ['visits' => [
        $entry(['document' => '3344556', 'unit_id' => $this->unit->id, 'entered_at' => CarbonImmutable::now()->subMinutes(5)->toIso8601String()]),
    ]])->assertOk()->assertJsonPath('visits.0.status', 'created');
    Notification::assertSentTo($this->rosa, VisitEntered::class);
});
