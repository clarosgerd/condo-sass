<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Actions\CloseRounds;
use App\Modules\Access\Enums\RoundStatus;
use App\Modules\Access\Models\RoundCheckpoint;
use App\Modules\Access\Models\RoundResult;
use App\Modules\Access\Models\RoundScan;
use App\Modules\Access\Models\RoundSchedule;
use App\Modules\Access\Notifications\RoundMissed;
use App\Modules\Access\Support\RoundSlots;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * RD1 (ACC-17): supervisión de rondas. Puntos con QR, rondas con horario, pasadas del guardia (con
 * GPS si hay, también sin conexión), cierre de cada vuelta y aviso a la administración si no se hizo.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-27 07:00', 'America/La_Paz'));
    $this->tenant = app(TenantContext::class);
    [$this->a, $this->b] = Condominium::factory()->count(2)->create(['timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => $this->tenant->run(($condominium ?? $this->a)->id, $callback);

    $this->member = function (CondominiumRole $role): User {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->a, $user, $role);

        return $user;
    };
    $this->login = fn (User $user) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->a->id]);
    $this->api = function (User $user, string $method, string $uri, array $body = []): TestResponse {
        app('auth')->forgetGuards();

        return $this->withToken($user->createToken('Teléfono')->plainTextToken)
            ->json($method, '/api/v1/'.$uri, $body, ['X-Condominium-Id' => (string) $this->a->id]);
    };
    $this->local = fn (string $at) => CarbonImmutable::parse($at, 'America/La_Paz')->utc();

    $this->admin = ($this->member)(CondominiumRole::Admin);
    $this->guard = ($this->member)(CondominiumRole::Guard);
    $this->board = ($this->member)(CondominiumRole::Board);

    [$this->gate, $this->pool] = ($this->in)(fn () => [
        RoundCheckpoint::query()->create(['name' => 'Portón']),
        RoundCheckpoint::query()->create(['name' => 'Piscina']),
    ]);
    // Ronda nocturna creada ayer a la tarde: 22:00 a 06:00, cada 2 horas, todos los días.
    $this->night = ($this->in)(function () {
        $schedule = RoundSchedule::query()->create([
            'name' => 'Nocturna', 'starts_at' => '22:00:00', 'ends_at' => '06:00:00', 'every_minutes' => 120,
            'days' => [1, 2, 3, 4, 5, 6, 7], 'checkpoint_ids' => [$this->gate->id, $this->pool->id],
        ]);
        $schedule->forceFill(['created_at' => ($this->local)('2026-12-26 18:00')])->save();

        return $schedule;
    });
    $this->scan = fn (RoundCheckpoint $checkpoint, string $at) => ($this->in)(fn () => RoundScan::query()->create([
        'checkpoint_id' => $checkpoint->id, 'scanned_by' => $this->guard->id, 'client_uuid' => (string) Str::uuid7(),
        'scanned_at' => ($this->local)($at),
    ]));
});

it('reparte una ronda que cruza la medianoche en vueltas, solo los días elegidos', function () {
    $slots = RoundSlots::between($this->night, CarbonImmutable::parse('2026-12-26'), CarbonImmutable::parse('2026-12-26'), 'America/La_Paz');

    expect(array_map(fn (array $slot) => $slot['start']->setTimezone('America/La_Paz')->format('d H:i').'-'.$slot['end']->setTimezone('America/La_Paz')->format('d H:i'), $slots))
        ->toBe(['26 22:00-27 00:00', '27 00:00-27 02:00', '27 02:00-27 04:00', '27 04:00-27 06:00']);

    // El 26/12/2026 es sábado (6): sin ese día no hay vueltas; la última se corta en ends_at.
    $weekdays = new RoundSchedule(['starts_at' => '08:00:00', 'ends_at' => '11:00:00', 'every_minutes' => 120, 'days' => [1, 2, 3, 4, 5], 'checkpoint_ids' => []]);
    expect(RoundSlots::between($weekdays, CarbonImmutable::parse('2026-12-26'), CarbonImmutable::parse('2026-12-26'), 'America/La_Paz'))->toBe([])
        ->and(array_map(fn (array $slot) => $slot['end']->setTimezone('America/La_Paz')->format('H:i'), RoundSlots::between($weekdays, CarbonImmutable::parse('2026-12-28'), CarbonImmutable::parse('2026-12-28'), 'America/La_Paz')))
        ->toBe(['10:00', '11:00']);
});

it('la administración arma puntos y rondas; portería no', function () {
    ($this->login)($this->admin)->post('/condominio/porteria/rondas/puntos', ['name' => 'Parqueo', 'hint' => 'Columna 3'])->assertSessionHasNoErrors();
    ($this->login)($this->admin)->post('/condominio/porteria/rondas/puntos', ['name' => 'parqueo'])->assertSessionHasErrors('name');
    $parking = ($this->in)(fn () => RoundCheckpoint::query()->where('name', 'Parqueo')->sole());
    expect($parking->token)->toHaveLength(24);

    ($this->login)($this->admin)->post('/condominio/porteria/rondas/horarios', [
        'name' => 'Mañana', 'starts_at' => '08:00', 'ends_at' => '12:00', 'every_minutes' => 60,
        'days' => [1, 2, 3, 4, 5], 'checkpoint_ids' => [$parking->id, $this->gate->id],
    ])->assertSessionHasNoErrors()->assertRedirect('/condominio/porteria/rondas/configurar');

    $other = ($this->in)(fn () => RoundCheckpoint::query()->create(['name' => 'Ajeno']), $this->b);
    ($this->login)($this->admin)->post('/condominio/porteria/rondas/horarios', [
        'name' => 'Mala', 'starts_at' => '08:00', 'ends_at' => '08:00', 'every_minutes' => 10,
        'days' => [], 'checkpoint_ids' => [$other->id],
    ])->assertSessionHasErrors(['ends_at', 'every_minutes', 'days']);
    ($this->login)($this->admin)->post('/condominio/porteria/rondas/horarios', [
        'name' => 'Mala', 'starts_at' => '08:00', 'ends_at' => '09:00', 'every_minutes' => 30,
        'days' => [1], 'checkpoint_ids' => [$other->id],
    ])->assertSessionHasErrors('checkpoint_ids');

    ($this->login)($this->admin)->put("/condominio/porteria/rondas/puntos/{$parking->id}", ['name' => 'Parqueo', 'is_active' => false])->assertSessionHasNoErrors();
    expect($parking->fresh()?->is_active)->toBeFalse();

    ($this->login)($this->guard)->post('/condominio/porteria/rondas/puntos', ['name' => 'X'])->assertForbidden();
    ($this->login)($this->guard)->get('/condominio/porteria/rondas/configurar')->assertForbidden();
    ($this->login)($this->admin)->get('/condominio/porteria/rondas/puntos/imprimir')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('condominium/access/rounds/print')->has('checkpoints', 2)
            ->where('checkpoints.0.qr', fn (string $qr) => str_starts_with($qr, 'data:image/svg+xml;base64,')));
});

it('el guardia anota sus pasadas en lote: con GPS, idempotentes, y con la hora del teléfono si es creíble', function () {
    $uuid = (string) Str::uuid7();
    $offline = ($this->local)('2026-12-27 05:10')->toIso8601String();
    $scans = [
        ['client_uuid' => $uuid, 'token' => 'RONDA:'.$this->gate->token, 'scanned_at' => $offline, 'latitude' => -16.5, 'longitude' => -68.15, 'accuracy' => 12.4],
        ['client_uuid' => (string) Str::uuid7(), 'token' => strtoupper($this->pool->token), 'scanned_at' => '2026-01-01T00:00:00Z'],
        ['client_uuid' => (string) Str::uuid7(), 'token' => 'RONDA:otro'],
    ];

    ($this->login)($this->guard)->postJson('/condominio/porteria/rondas/marcas', ['scans' => $scans])->assertOk()
        ->assertJsonPath('scans.0.status', 'recorded')->assertJsonPath('scans.0.checkpoint', 'Portón')
        ->assertJsonPath('scans.1.status', 'recorded')
        ->assertJsonPath('scans.2.status', 'unknown');
    ($this->login)($this->guard)->postJson('/condominio/porteria/rondas/marcas', ['scans' => [$scans[0]]])->assertOk()
        ->assertJsonPath('scans.0.status', 'duplicate');

    $gate = ($this->in)(fn () => RoundScan::query()->where('client_uuid', $uuid)->sole());
    $pool = ($this->in)(fn () => RoundScan::query()->where('checkpoint_id', $this->pool->id)->sole());
    expect($gate->scanned_at->toIso8601String())->toBe($offline)
        ->and($gate->latitude)->toBe('-16.500000')
        ->and($gate->accuracy_m)->toBe(12)
        ->and($gate->scanned_by)->toBe($this->guard->id)
        // Una hora de hace un año no se cree: vale la del servidor.
        ->and($pool->scanned_at->toIso8601String())->toBe(now()->utc()->toIso8601String())
        ->and($pool->device_scanned_at)->toBeNull();

    ($this->login)($this->board)->postJson('/condominio/porteria/rondas/marcas', ['scans' => $scans])->assertForbidden();
});

it('cierra cada vuelta terminada y avisa a la administración las que no se hicieron, una sola vez', function () {
    Notification::fake();
    ($this->scan)($this->gate, '2026-12-26 22:30');
    ($this->scan)($this->pool, '2026-12-26 22:40');
    ($this->scan)($this->gate, '2026-12-27 00:30');
    // Una pasada de antes de crear la ronda no cuenta para nada.
    ($this->scan)($this->gate, '2026-12-26 17:00');

    $result = ($this->in)(fn () => app(CloseRounds::class)->handle());

    expect($result)->toBe(['closed' => 4, 'missed' => 2]);
    $results = ($this->in)(fn () => RoundResult::query()->orderBy('slot_start')->get());
    expect($results->map(fn (RoundResult $row) => $row->status)->all())
        ->toBe([RoundStatus::Complete, RoundStatus::Incomplete, RoundStatus::Missed, RoundStatus::Missed])
        ->and($results[1]->missing)->toBe(['Piscina'])
        ->and($results[2]->notified_at)->not->toBeNull()
        ->and($results[0]->notified_at)->toBeNull();

    Notification::assertSentTo($this->admin, RoundMissed::class, fn (RoundMissed $notice) => $notice->round === 'Nocturna' && $notice->when === '27/12 02:00–04:00');
    Notification::assertSentToTimes($this->admin, RoundMissed::class, 2);
    Notification::assertNotSentTo([$this->guard, $this->board], RoundMissed::class);

    Artisan::call('porteria:cerrar-rondas');
    expect(($this->in)(fn () => RoundResult::query()->count()))->toBe(4);
    Notification::assertSentToTimes($this->admin, RoundMissed::class, 2);
});

it('la supervisión muestra cada vuelta del día y las pasadas; el directorio la ve, portería no', function () {
    ($this->scan)($this->gate, '2026-12-26 22:30');
    ($this->scan)($this->pool, '2026-12-26 22:40');
    ($this->in)(fn () => app(CloseRounds::class)->handle());

    ($this->login)($this->board)->get('/condominio/porteria/rondas?date=2026-12-26')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('condominium/access/rounds/index')
            ->has('rounds', 4)
            ->where('rounds.0.status', 'complete')
            ->where('rounds.3.status', 'missed')
            ->has('scans', 2)
            ->where('can_manage', false));

    // Hoy: la vuelta de las 22:00 todavía no empezó.
    ($this->login)($this->admin)->get('/condominio/porteria/rondas')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('date', '2026-12-27')
            ->where('rounds.0.status', 'upcoming')->where('can_manage', true));

    ($this->login)($this->guard)->get('/condominio/porteria/rondas')->assertForbidden();
});

it('el guardia ve la vuelta en curso con sus puntos, en la web y en la app', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-27 23:10', 'America/La_Paz'));
    ($this->scan)($this->pool, '2026-12-27 22:50');

    ($this->login)($this->guard)->get('/condominio/porteria/rondas/hacer')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('condominium/access/rounds/scan')
            ->has('checkpoints', 2)
            ->has('current', 1)
            ->where('current.0.schedule', 'Nocturna')
            ->where('current.0.checkpoints', [
                ['id' => $this->gate->id, 'name' => 'Portón', 'done' => false],
                ['id' => $this->pool->id, 'name' => 'Piscina', 'done' => true],
            ]));

    ($this->api)($this->guard, 'GET', 'guard/rounds')->assertOk()
        ->assertJsonPath('current.0.checkpoints.1.done', true)
        ->assertJsonPath('checkpoints.0.token', fn (string $token) => in_array($token, [$this->gate->token, $this->pool->token], true));
    ($this->api)($this->guard, 'POST', 'guard/rounds/scans', ['scans' => [['client_uuid' => (string) Str::uuid7(), 'token' => $this->gate->token]]])
        ->assertOk()->assertJsonPath('scans.0.status', 'recorded');
    ($this->api)($this->board, 'GET', 'guard/rounds')->assertForbidden();
});
