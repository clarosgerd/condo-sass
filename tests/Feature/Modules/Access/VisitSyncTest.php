<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Actions\CreateVisitInvitation;
use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
use App\Modules\Access\Models\AccessPoint;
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
use Illuminate\Testing\TestResponse;

/*
 * Z1 (ACC-14): el lote que manda portería al volver la conexión, por la API v1 y por la web.
 */

beforeEach(function () {
    // Sábado 19/12/2026, 10:00 en La Paz.
    $this->travelTo(CarbonImmutable::parse('2026-12-19 14:00:00', 'UTC'));
    Notification::fake();

    $this->tenant = app(TenantContext::class);
    [$this->a, $this->b] = Condominium::factory()->count(2)->create(['timezone' => 'America/La_Paz']);
    app(EnsureDefaultAccessPoint::class)->handle($this->a->id);
    app(EnsureDefaultAccessPoint::class)->handle($this->b->id);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => $this->tenant->run(($condominium ?? $this->a)->id, $callback);
    $this->point = ($this->in)(fn () => AccessPoint::query()->sole());
    $this->unit = ($this->in)(fn () => Unit::factory()->create(['code' => 'A-101']));
    $this->rosa = User::factory()->create(['email' => 'rosa@demo.test', 'name' => 'Rosa']);
    ($this->in)(fn () => app(AddResident::class)->handle($this->unit, ['name' => 'Rosa', 'email' => 'rosa@demo.test', 'relation' => 'owner']));

    $this->guard = User::factory()->create();
    app(AddMember::class)->handle($this->a, $this->guard, CondominiumRole::Guard);

    $this->api = function (array $data, ?User $user = null, ?Condominium $condominium = null): TestResponse {
        app('auth')->forgetGuards();
        $token = ($user ?? $this->guard)->createToken('Android')->plainTextToken;

        return $this->withToken($token)->postJson('/api/v1/sync/visits', $data, ['X-Condominium-Id' => (string) ($condominium ?? $this->a)->id]);
    };
    $this->web = fn (array $data, ?User $user = null) => $this->actingAs($user ?? $this->guard)
        ->withSession([ResolveCondominium::SESSION_KEY => $this->a->id])
        ->postJson('/condominio/porteria/sincronizar', $data);
    $this->entry = fn (array $data = []) => [
        'client_uuid' => (string) Str::uuid7(), 'type' => 'person', 'document' => '5123456', 'unit_id' => $this->unit->id,
        'access_point_id' => $this->point->id, 'entered_at' => CarbonImmutable::now()->subMinutes(10)->toIso8601String(), ...$data,
    ];
});

it('guarda ingresos y salidas con la hora del teléfono, y repetir el lote no duplica', function () {
    $first = ($this->entry)(['document' => ' 51 23456 ', 'name' => 'Carlos', 'entered_at' => '2026-12-19T09:20:00-04:00']);
    $second = ($this->entry)(['document' => null, 'name' => 'Delivery', 'type' => 'delivery', 'unit_id' => null]);
    $batch = [
        'visits' => [$first, $second],
        'exits' => [['client_uuid' => $first['client_uuid'], 'exited_at' => '2026-12-19T09:40:00-04:00']],
    ];

    ($this->api)($batch)->assertOk()
        ->assertJsonPath('visits.*.status', ['created', 'created'])
        ->assertJsonPath('visits.0.client_uuid', $first['client_uuid'])
        ->assertJsonPath('visits.0.warnings', [])
        ->assertJsonPath('exits.0.status', 'exited');

    $visit = ($this->in)(fn () => Visit::query()->where('client_uuid', $first['client_uuid'])->sole());
    expect($visit->document)->toBe('5123456')
        ->and($visit->entered_at->eq(CarbonImmutable::parse('2026-12-19 13:20:00', 'UTC')))->toBeTrue()
        ->and($visit->device_entered_at->eq($visit->entered_at))->toBeTrue()
        ->and($visit->exited_at->eq(CarbonImmutable::parse('2026-12-19 13:40:00', 'UTC')))->toBeTrue()
        ->and($visit->device_exited_at->eq($visit->exited_at))->toBeTrue()
        ->and($visit->registered_by)->toBe($this->guard->id)
        ->and($visit->exited_by)->toBe($this->guard->id);

    // El mismo lote otra vez: nada nuevo y la salida conserva su hora.
    ($this->api)($batch)->assertOk()
        ->assertJsonPath('visits.*.status', ['duplicate', 'duplicate'])
        ->assertJsonPath('visits.0.id', $visit->id)
        ->assertJsonPath('exits.0.status', 'duplicate');

    expect(($this->in)(fn () => Visit::query()->count()))->toBe(2);
});

it('rechaza solo el ítem malo y explica por qué', function () {
    $good = ($this->entry)();
    $foreignUnit = ($this->in)(fn () => Unit::factory()->create(), $this->b);

    ($this->api)(['visits' => [
        ($this->entry)(['document' => null, 'name' => null]),
        $good,
        ($this->entry)(['entered_at' => CarbonImmutable::now()->addMinutes(20)->toIso8601String()]),
        ($this->entry)(['entered_at' => CarbonImmutable::now()->subHours(73)->toIso8601String()]),
        ($this->entry)(['unit_id' => $foreignUnit->id]),
        ['type' => 'person'],
    ], 'exits' => [['client_uuid' => (string) Str::uuid7(), 'exited_at' => CarbonImmutable::now()->toIso8601String()]]])
        ->assertOk()
        ->assertJsonPath('visits.*.status', ['rejected', 'created', 'rejected', 'rejected', 'rejected', 'rejected'])
        ->assertJsonPath('visits.0.errors.document.0', 'Anotá el CI o el nombre.')
        ->assertJsonPath('visits.2.errors.entered_at.0', 'La hora es futura: revisá la hora del teléfono.')
        ->assertJsonPath('visits.3.errors.entered_at.0', 'Pasaron más de 72 horas: avisale a la administración.')
        ->assertJsonPath('visits.4.errors.unit_id.0', 'La vivienda no es de este condominio.')
        ->assertJsonPath('visits.5.client_uuid', null)
        ->assertJsonPath('exits.0.status', 'rejected')
        ->assertJsonPath('exits.0.errors.client_uuid.0', 'No encontramos ese ingreso.');

    expect(($this->in)(fn () => Visit::query()->pluck('client_uuid')->all()))->toBe([$good['client_uuid']]);

    // Un reloj apenas adelantado vale como ahora.
    $ahead = ($this->entry)(['entered_at' => CarbonImmutable::now()->addMinutes(3)->toIso8601String()]);
    ($this->api)(['visits' => [$ahead]])->assertJsonPath('visits.0.status', 'created');
    expect(($this->in)(fn () => Visit::query()->where('client_uuid', $ahead['client_uuid'])->sole()->entered_at->eq(now())))->toBeTrue();

    ($this->api)([])->assertUnprocessable()->assertJsonPath('error.fields.visits.0', 'Mandá ingresos o salidas.');
    ($this->api)(['visits' => array_fill(0, 201, [])])->assertUnprocessable()->assertJsonPath('error.fields.visits.0', 'Van hasta 200 ingresos por lote.');
});

it('acepta vivienda y punto ya desactivados: el ingreso ocurrió cuando estaban activos', function () {
    ($this->in)(function () {
        $this->unit->update(['is_active' => false]);
        $this->point->update(['is_active' => false]);
    });

    ($this->api)(['visits' => [($this->entry)()]])->assertOk()->assertJsonPath('visits.0.status', 'created');
});

it('con una invitación que ya no deja entrar guarda el ingreso como visita común y avisa', function () {
    $invitation = ($this->in)(fn () => app(CreateVisitInvitation::class)->handle([
        'unit_id' => $this->unit->id, 'type' => 'person', 'name' => 'Lucía Fernández', 'document' => null, 'plate' => null,
        'valid_from' => CarbonImmutable::now()->subHour(), 'valid_until' => CarbonImmutable::now()->addHours(5), 'max_uses' => 1, 'instructions' => null,
    ], $this->rosa->id));
    $used = ($this->entry)(['document' => null, 'invitation' => $invitation->token()]);
    $again = ($this->entry)(['document' => null, 'invitation' => $invitation->token()]);

    ($this->api)(['visits' => [$used, $again]])->assertOk()
        ->assertJsonPath('visits.*.status', ['created', 'created'])
        ->assertJsonPath('visits.0.warnings', [])
        ->assertJsonPath('visits.1.warnings.0.code', 'invitation')
        ->assertJsonPath('visits.1.warnings.0.message', 'La invitación de Lucía Fernández ya se usó.');

    [$first, $second] = ($this->in)(fn () => Visit::query()->orderBy('id')->get()->all());
    expect($first->source)->toBe('invitation')
        ->and($first->name)->toBe('Lucía Fernández')
        ->and($second->source)->toBe('guard')
        ->and($second->visit_invitation_id)->toBeNull()
        ->and($second->name)->toBe('Sin nombre (invitación no válida)')
        ->and($second->notes)->toBe('Sin conexión, con invitación: La invitación de Lucía Fernández ya se usó.');
});

it('marca a la persona restringida y avisa al residente solo si el ingreso es reciente', function () {
    ($this->in)(fn () => RestrictedPerson::query()->create(['document' => '999', 'name' => 'Ricardo', 'reason' => 'Daños']));

    ($this->api)(['visits' => [
        ($this->entry)(['document' => '999']),
        ($this->entry)(['document' => '111', 'entered_at' => CarbonImmutable::now()->subHours(2)->toIso8601String()]),
    ]])->assertOk()
        ->assertJsonPath('visits.0.warnings.0.code', 'restricted')
        ->assertJsonPath('visits.1.warnings', []);

    expect(($this->in)(fn () => Visit::query()->where('document', '999')->sole()->restricted_person_id))->not->toBeNull();
    Notification::assertSentToTimes($this->rosa, VisitEntered::class, 1);
});

it('sirve igual desde la portería web, solo para quien registra y en su condominio', function () {
    $entry = ($this->entry)();

    ($this->web)(['visits' => [$entry]])->assertOk()->assertJsonPath('visits.0.status', 'created');

    $resident = $this->rosa;
    ($this->web)(['visits' => [($this->entry)()]], $resident)->assertForbidden();
    ($this->api)(['visits' => [($this->entry)()]], $resident)->assertForbidden();

    // El mismo client_uuid en otro condominio: se rechaza sin decir de dónde es.
    $guardB = User::factory()->create();
    app(AddMember::class)->handle($this->b, $guardB, CondominiumRole::Guard);
    $pointB = ($this->in)(fn () => AccessPoint::query()->sole(), $this->b);

    ($this->api)(['visits' => [[...$entry, 'unit_id' => null, 'access_point_id' => $pointB->id]], 'exits' => [['client_uuid' => $entry['client_uuid'], 'exited_at' => now()->toIso8601String()]]], $guardB, $this->b)
        ->assertOk()
        ->assertJsonPath('visits.0.status', 'rejected')
        ->assertJsonPath('visits.0.errors.client_uuid.0', 'El registro no es válido. Volvé a cargar la página.')
        ->assertJsonPath('exits.0.status', 'rejected');
});
