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
 * P2 (ACC-11): portería reconoce por el CI a las visitas frecuentes y avisa si no es su día u
 * horario. Avisa, no bloquea.
 */

beforeEach(function () {
    // Lunes 21/12/2026, 10:00 en La Paz.
    $this->at = fn (string $local) => $this->travelTo(CarbonImmutable::parse($local, 'America/La_Paz')->utc());
    ($this->at)('2026-12-21 10:00');

    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureDefaultAccessPoint::class)->handle($this->condominium->id);
    $this->in = fn (Closure $callback) => app(TenantContext::class)->run($this->condominium->id, $callback);
    $this->unit = ($this->in)(fn () => Unit::factory()->create(['code' => 'A-101']));
    $this->other = ($this->in)(fn () => Unit::factory()->create(['code' => 'B-202']));
    $this->rosa = User::factory()->create(['email' => 'rosa@demo.test', 'name' => 'Rosa']);
    ($this->in)(fn () => app(AddResident::class)->handle($this->unit, ['name' => 'Rosa', 'email' => 'rosa@demo.test', 'relation' => 'owner']));

    $this->guard = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $this->guard, CondominiumRole::Guard);
    $this->asGuard = fn () => $this->actingAs($this->guard)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);

    $this->visitor = fn (array $overrides = []) => ($this->in)(fn () => AuthorizedVisitor::query()->create([
        'unit_id' => $this->unit->id, 'host_id' => $this->rosa->id, 'type' => 'domestic', 'name' => 'Juana Choque', 'document' => '3344556',
        'days' => [1, 3, 5], 'starts_at' => '08:00', 'ends_at' => '17:00', ...$overrides,
    ]));
    $this->lookup = fn (string $ci = '3344556') => ($this->asGuard)()->getJson('/condominio/porteria/sugerencias?ci='.$ci)->assertOk()->json('frequent');
    $this->enter = function (array $overrides = []) {
        ($this->asGuard)()->post('/condominio/porteria/ingresos', [
            'client_uuid' => (string) Str::uuid7(), 'type' => 'person', 'document' => '3344556', 'unit_id' => $this->unit->id,
            'access_point_id' => ($this->in)(fn () => AccessPoint::query()->value('id')), ...$overrides,
        ])->assertSessionHasNoErrors();

        return ($this->in)(fn () => Visit::query()->latest('id')->firstOrFail());
    };
});

it('la reconoce al escribir el CI completo', function () {
    ($this->visitor)(['plate' => '1234ABC']);

    expect(($this->lookup)('3344%20556'))->toBe([[
        'name' => 'Juana Choque', 'plate' => '1234ABC', 'unit_id' => $this->unit->id, 'type_label' => 'Personal doméstico',
        'schedule' => 'Lun, Mié, Vie · 08:00 a 17:00', 'status' => 'expected',
    ]])->and(($this->lookup)('334455'))->toBe([]);
});

it('sabe si la esperan a esa hora, en la hora del condominio', function (array $schedule, string $local, string $status) {
    ($this->visitor)($schedule);
    ($this->at)($local);

    expect(($this->lookup)()[0]['status'])->toBe($status);
})->with([
    'al empezar' => [[], '2026-12-21 08:00', 'expected'],
    'al terminar' => [[], '2026-12-21 17:00', 'expected'],
    'antes de hora' => [[], '2026-12-21 07:59', 'off_schedule'],
    'después de hora' => [[], '2026-12-21 17:01', 'off_schedule'],
    'otro día' => [[], '2026-12-22 10:00', 'off_schedule'],
    'de noche en La Paz ya es otro día en UTC' => [['starts_at' => null, 'ends_at' => null], '2026-12-21 22:00', 'expected'],
    'turno de noche, al empezar' => [['days' => [1], 'starts_at' => '22:00', 'ends_at' => '06:00'], '2026-12-21 23:00', 'expected'],
    'turno de noche, de madrugada' => [['days' => [1], 'starts_at' => '22:00', 'ends_at' => '06:00'], '2026-12-22 05:00', 'expected'],
    'la madrugada anterior a su turno' => [['days' => [1], 'starts_at' => '22:00', 'ends_at' => '06:00'], '2026-12-21 05:00', 'off_schedule'],
    'turno del domingo, la madrugada del lunes' => [['days' => [7], 'starts_at' => '22:00', 'ends_at' => '06:00'], '2026-12-21 05:00', 'expected'],
]);

it('el ingreso queda anotado como frecuente', function () {
    $visitor = ($this->visitor)();
    $visit = ($this->enter)();

    expect($visit->only(['authorized_visitor_id', 'off_schedule', 'source']))->toBe(['authorized_visitor_id' => $visitor->id, 'off_schedule' => false, 'source' => 'guard']);
    ($this->asGuard)()->get('/condominio/porteria')->assertInertia(fn (Assert $page) => $page
        ->where('inside.0.frequent', true)->where('inside.0.off_schedule', false));
});

it('fuera de horario avisa, registra igual y lo deja marcado aunque después cambie el horario', function () {
    $visitor = ($this->visitor)();
    ($this->at)('2026-12-22 10:00');

    $visit = ($this->enter)();
    expect($visit->off_schedule)->toBeTrue();
    ($this->asGuard)()->get('/condominio/porteria')->assertInertia(fn (Assert $page) => $page->where('inside.0.off_schedule', true));

    ($this->in)(fn () => $visitor->update(['days' => [1, 2, 3]]));
    expect($visit->fresh()->off_schedule)->toBeTrue();
});

it('una pausada avisa y entra como cualquier visita', function () {
    ($this->visitor)(['is_active' => false]);

    expect(($this->lookup)()[0]['status'])->toBe('paused')
        ->and(($this->enter)()->only(['authorized_visitor_id', 'off_schedule']))->toBe(['authorized_visitor_id' => null, 'off_schedule' => false]);
});

it('no vale si quien la cargó ya no vive ahí; la de la administración, sí', function () {
    ($this->visitor)();
    ($this->in)(fn () => UnitResident::query()->where('user_id', $this->rosa->id)->update(['until' => '2026-12-20']));

    expect(($this->lookup)())->toBe([])
        ->and(($this->enter)()->authorized_visitor_id)->toBeNull();

    ($this->visitor)(['by_administration' => true]);
    expect(($this->lookup)())->toHaveCount(1);

    ($this->in)(fn () => $this->unit->update(['is_active' => false]));
    expect(($this->lookup)())->toBe([]);
});

it('si trabaja en varias unidades salen todas, y vale solo para la que se elige', function () {
    $first = ($this->visitor)(['days' => [2]]);
    $second = ($this->visitor)(['unit_id' => $this->other->id, 'by_administration' => true]);
    // La misma unidad, cargada también por la administración: vale la que la espera hoy.
    $better = ($this->visitor)(['by_administration' => true]);

    expect(array_map(fn ($match) => [$match['unit_id'], $match['status']], ($this->lookup)()))->toEqualCanonicalizing([
        [$this->unit->id, 'expected'], [$this->other->id, 'expected'],
    ])
        ->and(($this->enter)()->authorized_visitor_id)->toBe($better->id)->not->toBe($first->id)
        ->and(($this->enter)(['unit_id' => $this->other->id])->authorized_visitor_id)->toBe($second->id)
        ->and(($this->enter)(['unit_id' => null])->authorized_visitor_id)->toBeNull();
});

it('con invitación no se mira el horario, y la alerta de restringidos sigue', function () {
    ($this->visitor)(['days' => [2]]);
    $person = ($this->in)(fn () => RestrictedPerson::query()->create(['document' => '3344556', 'reason' => 'Daños']));
    $invitation = ($this->in)(fn () => app(CreateVisitInvitation::class)->handle([
        'unit_id' => $this->unit->id, 'type' => 'person', 'name' => 'Juana', 'document' => '3344556', 'plate' => null,
        'valid_from' => CarbonImmutable::now()->subHour(), 'valid_until' => CarbonImmutable::now()->addHour(), 'max_uses' => 1, 'instructions' => null,
    ], $this->rosa->id));

    expect(($this->enter)()->only(['off_schedule', 'restricted_person_id']))->toBe(['off_schedule' => true, 'restricted_person_id' => $person->id])
        ->and(($this->enter)(['invitation' => $invitation->code])->only(['off_schedule', 'visit_invitation_id']))->toBe(['off_schedule' => false, 'visit_invitation_id' => $invitation->id]);
});

it('las de otro condominio no aparecen', function () {
    $foreign = Condominium::factory()->create();
    app(TenantContext::class)->run($foreign->id, fn () => AuthorizedVisitor::query()->create([
        'unit_id' => Unit::factory()->create()->id, 'host_id' => $this->rosa->id, 'by_administration' => true, 'type' => 'frequent',
        'name' => 'Ajena', 'document' => '3344556', 'days' => [1],
    ]));

    expect(($this->lookup)())->toBe([]);
});
