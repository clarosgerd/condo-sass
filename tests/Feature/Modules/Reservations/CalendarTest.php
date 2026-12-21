<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Models\AmenityBlock;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * RS3 (RES-02): calendario por área (día, semana, mes) y lista con filtros. Lunes 21/12/2026, 09:00 en
 * La Paz.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00', 'America/La_Paz')->utc());
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback) => app(TenantContext::class)->run($this->condominium->id, $callback);
    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
    $this->amenity = fn (array $overrides = []) => ($this->in)(fn () => Amenity::query()->create([
        'name' => 'Salón', 'days' => [1, 2, 3, 4, 5, 6, 7], 'opens_at' => '10:00', 'closes_at' => '22:30',
        'min_minutes' => 60, 'max_minutes' => 480, 'min_notice_hours' => 0, 'max_advance_days' => 90, ...$overrides,
    ]));
    $this->salon = ($this->amenity)();
    $this->unit = ($this->in)(fn () => Unit::factory()->create(['code' => 'A-101']));
    $this->local = fn (string $at) => CarbonImmutable::parse($at, 'America/La_Paz')->utc();
    $this->reservation = fn (string $from, string $to, string $status = 'approved', ?Amenity $amenity = null, ?string $note = null) => ($this->in)(fn () => Reservation::query()->create([
        'amenity_id' => ($amenity ?? $this->salon)->id, 'unit_id' => $this->unit->id, 'status' => $status, 'note' => $note,
        'starts_at' => ($this->local)($from), 'ends_at' => ($this->local)($to),
    ]));
});

it('arma la semana con los días, las horas del área y cada bloqueo cortado por día', function () {
    ($this->reservation)('2026-12-23 18:00', '2026-12-23 21:00', 'approved', null, 'Cumpleaños');
    ($this->reservation)('2026-12-24 11:00', '2026-12-24 13:00', 'pending');
    ($this->reservation)('2026-12-25 11:00', '2026-12-25 13:00', 'cancelled');
    ($this->in)(fn () => AmenityBlock::query()->create(['amenity_id' => $this->salon->id, 'reason' => 'Pintura',
        'starts_at' => ($this->local)('2026-12-26 00:00'), 'ends_at' => ($this->local)('2026-12-28 00:00')]));

    ($this->as)(CondominiumRole::Admin)->get(route('condominium.reservations.calendar', ['area' => $this->salon->id, 'vista' => 'week', 'fecha' => '2026-12-23']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('condominium/reservations/calendar')
            ->where('amenity_id', $this->salon->id)
            ->where('calendar.view', 'week')
            ->where('calendar.days.0.date', '2026-12-21')
            ->where('calendar.days.6.date', '2026-12-27')
            ->where('calendar.prev', '2026-12-16')
            ->where('calendar.next', '2026-12-30')
            ->where('calendar.today', '2026-12-21')
            // 10:00 a 22:30 del área: hasta las 23.
            ->where('calendar.hours', ['from' => 10, 'to' => 23])
            // La cancelada no aparece; el bloqueo del sábado al lunes se corta en sábado y domingo.
            ->has('calendar.items', 4)
            ->where('calendar.items.0', ['date' => '2026-12-23', 'start' => '18:00', 'end' => '21:00', 'kind' => 'reservation', 'id' => ($this->in)(fn () => Reservation::query()->where('note', 'Cumpleaños')->value('id')), 'label' => 'A-101', 'status' => 'approved', 'detail' => 'Cumpleaños'])
            ->where('calendar.items.1.status', 'pending')
            ->where('calendar.items.2.date', '2026-12-26')->where('calendar.items.2.end', '24:00')->where('calendar.items.2.label', 'Pintura')
            ->where('calendar.items.3.date', '2026-12-27')->where('calendar.items.3.start', '00:00'));
});

it('arma el mes de lunes a domingo y el día con las horas ampliadas si algo cae afuera', function () {
    ($this->as)(CondominiumRole::Admin)->get(route('condominium.reservations.calendar', ['area' => $this->salon->id, 'vista' => 'month', 'fecha' => '2026-12-21']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('calendar.days', 35)
            ->where('calendar.days.0', ['date' => '2026-11-30', 'in_range' => false])
            ->where('calendar.days.1', ['date' => '2026-12-01', 'in_range' => true])
            ->where('calendar.days.34', ['date' => '2027-01-03', 'in_range' => false])
            ->where('calendar.prev', '2026-11-01')
            ->where('calendar.next', '2027-01-01'));

    // Una reserva cargada antes de cambiar el horario (08:00) amplía la vista del día.
    ($this->reservation)('2026-12-22 08:00', '2026-12-22 09:30');
    ($this->as)(CondominiumRole::Admin)->get(route('condominium.reservations.calendar', ['area' => $this->salon->id, 'vista' => 'day', 'fecha' => '2026-12-22']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('calendar.days', 1)
            ->where('calendar.hours', ['from' => 8, 'to' => 23])
            ->has('calendar.items', 1));

    // Sin área, vista o fecha válidas: la primera área activa, la semana y hoy.
    $inactive = ($this->amenity)(['name' => 'Antiguo', 'is_active' => false]);
    ($this->as)(CondominiumRole::Admin)->get(route('condominium.reservations.calendar', ['vista' => 'año', 'fecha' => '2026-02-31']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('amenity_id', $this->salon->id)
            ->where('calendar.view', 'week')
            ->where('calendar.date', '2026-12-21')
            ->where('amenities.1.id', $inactive->id));
});

it('la lista filtra por estado, área, vivienda y días del condominio', function () {
    $grill = ($this->amenity)(['name' => 'Parrillero']);
    $other = ($this->in)(fn () => Unit::factory()->create(['code' => 'B-1']));
    ($this->reservation)('2026-12-22 11:00', '2026-12-22 13:00', 'approved', null, 'uno');
    ($this->reservation)('2026-12-23 11:00', '2026-12-23 13:00', 'pending', $grill, 'dos');
    ($this->reservation)('2026-12-24 11:00', '2026-12-24 13:00', 'cancelled', null, 'tres');
    ($this->reservation)('2026-12-20 11:00', '2026-12-20 13:00', 'approved', null, 'pasada');
    ($this->in)(fn () => Reservation::query()->create(['amenity_id' => $grill->id, 'unit_id' => $other->id, 'status' => 'approved',
        'starts_at' => ($this->local)('2026-12-26 20:00'), 'ends_at' => ($this->local)('2026-12-26 22:00'), 'note' => 'otra vivienda']));
    $read = function (array $query) {
        $notes = [];
        ($this->as)(CondominiumRole::Admin)->get(route('condominium.reservations.index', $query))
            ->assertInertia(function (Assert $page) use (&$notes) {
                $notes = array_column($page->toArray()['props']['reservations']['data'], 'note');
            });

        return $notes;
    };

    expect($read([]))->toBe(['uno', 'dos', 'otra vivienda'])
        ->and($read(['status' => 'all']))->toBe(['pasada', 'uno', 'dos', 'tres', 'otra vivienda'])
        ->and($read(['status' => 'cancelled']))->toBe(['tres'])
        ->and($read(['status' => 'all', 'area' => $grill->id]))->toBe(['dos', 'otra vivienda'])
        ->and($read(['unit' => $other->id]))->toBe(['otra vivienda'])
        ->and($read(['status' => 'all', 'from' => '2026-12-22', 'to' => '2026-12-23']))->toBe(['uno', 'dos'])
        ->and($read(['status' => 'all', 'q' => 'pas']))->toBe(['pasada'])
        ->and($read(['status' => 'all', 'sort' => 'starts_at', 'direction' => 'desc'])[0])->toBe('otra vivienda')
        ->and($read(['status' => 'raro', 'from' => '2026-13-01']))->toBe(['uno', 'dos', 'otra vivienda']);
});

it('el calendario lo ven administración y directorio; nadie más', function () {
    ($this->as)(CondominiumRole::Board)->get(route('condominium.reservations.calendar'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.manage', false));

    foreach ([CondominiumRole::Owner, CondominiumRole::Tenant, CondominiumRole::Guard, CondominiumRole::Accountant, CondominiumRole::Maintenance] as $role) {
        ($this->as)($role)->get(route('condominium.reservations.calendar'))->assertForbidden();
    }
});
