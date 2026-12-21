<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Reservations\Actions\CreateReservation;
use App\Modules\Reservations\Enums\ReservationStatus;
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
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * RS2 (RES-03, RES-06, RES-07): reservas de la administración, reglas del área, solapes y bloqueos.
 * Lunes 21/12/2026, 09:00 en La Paz.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00', 'America/La_Paz')->utc());
    [$this->a, $this->b] = Condominium::factory()->count(2)->create(['timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => app(TenantContext::class)->run(($condominium ?? $this->a)->id, $callback);
    $this->admin = User::factory()->create();
    app(AddMember::class)->handle($this->a, $this->admin, CondominiumRole::Admin);
    $this->as = function (CondominiumRole $role) {
        $user = $role === CondominiumRole::Admin ? $this->admin : User::factory()->create();

        if ($role !== CondominiumRole::Admin) {
            app(AddMember::class)->handle($this->a, $user, $role);
        }

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->a->id]);
    };
    $this->amenity = fn (array $overrides = [], ?Condominium $condominium = null) => ($this->in)(fn () => Amenity::query()->create([
        'name' => 'Salón', 'days' => [1, 2, 3, 4, 5, 6, 7], 'opens_at' => '10:00', 'closes_at' => '23:00',
        'min_minutes' => 120, 'max_minutes' => 480, 'min_notice_hours' => 48, 'max_advance_days' => 90,
        'monthly_limit' => 2, 'requires_approval' => true, ...$overrides,
    ]), $condominium);
    $this->unit = fn (string $code = 'A-101', ?Condominium $condominium = null) => ($this->in)(fn () => Unit::factory()->create(['code' => $code]), $condominium);
    $this->salon = ($this->amenity)();
    $this->u1 = ($this->unit)('A-101');
    $this->u2 = ($this->unit)('A-102');
    $this->reserve = fn (array $overrides = []) => ($this->as)(CondominiumRole::Admin)->post(route('condominium.reservations.store'), [
        'amenity_id' => $this->salon->id, 'unit_id' => $this->u1->id, 'date' => '2026-12-22', 'start' => '14:00', 'end' => '18:00', ...$overrides,
    ]);
    $this->at = fn (string $local) => CarbonImmutable::parse($local, 'America/La_Paz');
    $this->residentReserves = fn (Amenity $amenity, Unit $unit, string $from, string $to) => ($this->in)(fn () => app(CreateReservation::class)->handle(
        $amenity, $unit->id, ($this->at)($from), ($this->at)($to), null, null, false,
    ));
});

it('la administración reserva aprobada, sin solapes, y al cancelar libera el horario', function () {
    // Mañana: la administración no tiene la anticipación de 48 horas.
    ($this->reserve)(['note' => '  Cumpleaños '])->assertRedirect(route('condominium.reservations.index'))->assertSessionHasNoErrors();
    $first = ($this->in)(fn () => Reservation::query()->sole());
    expect($first->status)->toBe(ReservationStatus::Approved)
        ->and($first->starts_at->toIso8601String())->toBe('2026-12-22T18:00:00+00:00')
        ->and($first->note)->toBe('Cumpleaños')
        ->and($first->decided_by)->toBe($this->admin->id);

    ($this->reserve)(['unit_id' => $this->u2->id, 'start' => '17:00', 'end' => '20:00'])
        ->assertSessionHasErrors(['starts_at' => 'Ese horario ya no está disponible.']);
    // Pegada a la anterior sí: los rangos son [inicio, fin).
    ($this->reserve)(['unit_id' => $this->u2->id, 'start' => '18:00', 'end' => '20:00'])->assertSessionHasNoErrors();

    ($this->as)(CondominiumRole::Admin)->get(route('condominium.reservations.index'))
        ->assertInertia(fn (Assert $page) => $page->component('condominium/reservations/index')
            ->has('reservations.data', 2)
            ->where('reservations.data.0.unit', 'A-101')
            ->where('reservations.data.0.date', '2026-12-22')
            ->where('reservations.data.0.start', '14:00')
            ->where('reservations.data.0.end', '18:00'));

    ($this->as)(CondominiumRole::Admin)->post(route('condominium.reservations.cancel', $first), ['reason' => 'Lo pidió el propietario'])
        ->assertSessionHasNoErrors();
    expect(($this->in)(fn () => $first->fresh())?->status)->toBe(ReservationStatus::Cancelled);
    ($this->as)(CondominiumRole::Admin)->post(route('condominium.reservations.cancel', $first))
        ->assertSessionHasErrors(['reservation' => 'Esa reserva ya no está vigente.']);
    ($this->reserve)(['unit_id' => $this->u2->id, 'start' => '15:00', 'end' => '17:00'])->assertSessionHasNoErrors();
});

it('aplica el horario, los días y la duración del área también a la administración', function () {
    ($this->reserve)(['start' => '08:00', 'end' => '11:00'])->assertSessionHasErrors(['starts_at' => 'Salón se puede usar de 10:00 a 23:00.']);
    ($this->reserve)(['start' => '14:00', 'end' => '15:00'])->assertSessionHasErrors(['ends_at' => 'La reserva tiene que durar entre 120 y 480 minutos.']);
    ($this->reserve)(['date' => '2026-12-20'])->assertSessionHasErrors(['starts_at' => 'Ese horario ya pasó.']);
    ($this->reserve)(['start' => '18:00', 'end' => '14:00'])->assertSessionHasErrors(['ends_at' => 'La reserva tiene que terminar después de empezar.']);
    ($this->reserve)(['unit_id' => 999999])->assertSessionHasErrors(['unit_id' => 'Elegí una vivienda activa del condominio.']);

    $weekend = ($this->amenity)(['name' => 'Parrillero', 'days' => [6, 7], 'opens_at' => null, 'closes_at' => null, 'min_minutes' => 60, 'max_minutes' => 300]);
    ($this->reserve)(['amenity_id' => $weekend->id])->assertSessionHasErrors(['starts_at' => 'Parrillero no se reserva ese día.']);
    // Todo el día: puede terminar justo a la medianoche.
    ($this->reserve)(['amenity_id' => $weekend->id, 'date' => '2026-12-26', 'start' => '20:00', 'end' => '00:00'])->assertSessionHasNoErrors();
    $late = ($this->in)(fn () => Reservation::query()->where('amenity_id', $weekend->id)->sole());
    expect($late->ends_at->toIso8601String())->toBe('2026-12-27T04:00:00+00:00');

    ($this->in)(fn () => $weekend->update(['is_active' => false]));
    ($this->reserve)(['amenity_id' => $weekend->id, 'date' => '2026-12-27', 'start' => '12:00', 'end' => '14:00'])
        ->assertSessionHasErrors(['amenity_id' => 'Esa área no se está ofreciendo para reservar.']);
});

it('al residente le aplica además la anticipación y el límite mensual, y queda pendiente si hay que aprobar', function () {
    expect(fn () => ($this->residentReserves)($this->salon, $this->u1, '2026-12-22 14:00', '2026-12-22 18:00'))
        ->toThrow(ValidationException::class, 'Hay que pedirla con al menos 48 horas de anticipación.');
    expect(fn () => ($this->residentReserves)($this->salon, $this->u1, '2027-03-22 14:00', '2027-03-22 18:00'))
        ->toThrow(ValidationException::class, 'Se puede pedir hasta 90 días antes.');

    $pending = ($this->residentReserves)($this->salon, $this->u1, '2026-12-24 14:00', '2026-12-24 18:00');
    expect($pending->status)->toBe(ReservationStatus::Pending)->and($pending->decided_at)->toBeNull();
    // Pendiente ocupa el horario.
    expect(fn () => ($this->residentReserves)($this->salon, $this->u2, '2026-12-24 16:00', '2026-12-24 19:00'))
        ->toThrow(ValidationException::class, 'Ese horario ya no está disponible.');

    ($this->residentReserves)($this->salon, $this->u1, '2026-12-26 14:00', '2026-12-26 18:00');
    expect(fn () => ($this->residentReserves)($this->salon, $this->u1, '2026-12-28 14:00', '2026-12-28 18:00'))
        ->toThrow(ValidationException::class, 'Tu vivienda ya tiene 2 reservas de Salón ese mes, el máximo.');
    // El mes siguiente cuenta aparte, y otra vivienda también.
    ($this->residentReserves)($this->salon, $this->u1, '2027-01-05 14:00', '2027-01-05 18:00');
    ($this->residentReserves)($this->salon, $this->u2, '2026-12-28 14:00', '2026-12-28 18:00');

    $grill = ($this->amenity)(['name' => 'Parrillero', 'requires_approval' => false, 'min_notice_hours' => 0]);
    expect(($this->residentReserves)($grill, $this->u1, '2026-12-21 12:00', '2026-12-21 14:00')->status)->toBe(ReservationStatus::Approved);
});

it('la base no deja dos reservas vigentes que se pisen, aunque se salteen las reglas', function () {
    $row = fn (string $status) => ['amenity_id' => $this->salon->id, 'unit_id' => $this->u1->id, 'starts_at' => '2026-12-30 18:00:00+00', 'ends_at' => '2026-12-30 22:00:00+00', 'status' => $status];
    ($this->in)(fn () => Reservation::query()->create($row('approved')));
    ($this->in)(fn () => Reservation::query()->create($row('cancelled')));
    ($this->in)(fn () => Reservation::query()->create($row('rejected')));

    expect(fn () => ($this->in)(fn () => Reservation::query()->create($row('pending'))))->toThrow(QueryException::class, 'reservations_no_overlap');
});

it('los bloqueos impiden reservar y muestran las reservas que ya estaban', function () {
    ($this->reserve)(['date' => '2026-12-23'])->assertSessionHasNoErrors();

    ($this->as)(CondominiumRole::Admin)->post(route('condominium.reservations.blocks.store', $this->salon), [
        'from' => '2026-12-23', 'to' => '2026-12-24', 'all_day' => '1', 'reason' => 'Pintura',
    ])->assertInertiaFlash('toast', ['type' => 'warning', 'message' => 'Bloqueo guardado. Toca 1 reserva ya hecha: revisala abajo.']);

    $block = ($this->in)(fn () => AmenityBlock::query()->sole());
    expect($block->starts_at->toIso8601String())->toBe('2026-12-23T04:00:00+00:00')
        ->and($block->ends_at->toIso8601String())->toBe('2026-12-25T04:00:00+00:00');

    ($this->reserve)(['date' => '2026-12-24', 'unit_id' => $this->u2->id])->assertSessionHasErrors(['starts_at' => 'Salón no está disponible en ese horario: Pintura.']);
    ($this->reserve)(['date' => '2026-12-25', 'unit_id' => $this->u2->id])->assertSessionHasNoErrors();

    ($this->as)(CondominiumRole::Admin)->get(route('condominium.reservations.blocks.index', $this->salon))
        ->assertInertia(fn (Assert $page) => $page->component('condominium/reservations/blocks')
            ->where('blocks.0.from', '2026-12-23')->where('blocks.0.to', '2026-12-24')->where('blocks.0.start', null)
            ->has('affected', 1)->where('affected.0.date', '2026-12-23'));

    // Con horas: solo ese tramo.
    ($this->as)(CondominiumRole::Admin)->post(route('condominium.reservations.blocks.store', $this->salon), [
        'from' => '2026-12-26', 'to' => '2026-12-26', 'all_day' => '0', 'start' => '10:00', 'end' => '13:00', 'reason' => 'Fumigación',
    ])->assertSessionHasNoErrors();
    ($this->reserve)(['date' => '2026-12-26', 'start' => '12:00', 'end' => '14:00'])->assertSessionHasErrors('starts_at');
    ($this->reserve)(['date' => '2026-12-26', 'start' => '13:00', 'end' => '15:00'])->assertSessionHasNoErrors();

    ($this->as)(CondominiumRole::Admin)->delete(route('condominium.reservations.blocks.destroy', [$this->salon, $block]))->assertSessionHasNoErrors();
    ($this->reserve)(['date' => '2026-12-24', 'unit_id' => $this->u2->id])->assertSessionHasNoErrors();

    ($this->as)(CondominiumRole::Admin)->post(route('condominium.reservations.blocks.store', $this->salon), [
        'from' => '2026-12-28', 'to' => '2026-12-27', 'all_day' => '1', 'reason' => 'x',
    ])->assertSessionHasErrors(['to' => 'El último día no puede ser antes del primero.']);
});

it('el directorio mira, los residentes y otros roles no entran, y nada cruza condominios', function () {
    ($this->reserve)()->assertSessionHasNoErrors();
    $reservation = ($this->in)(fn () => Reservation::query()->sole());

    ($this->as)(CondominiumRole::Board)->get(route('condominium.reservations.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.manage', false)->has('reservations.data', 1));
    ($this->as)(CondominiumRole::Board)->get(route('condominium.reservations.create'))->assertForbidden();
    ($this->as)(CondominiumRole::Board)->post(route('condominium.reservations.cancel', $reservation))->assertForbidden();
    ($this->as)(CondominiumRole::Board)->get(route('condominium.reservations.blocks.index', $this->salon))->assertForbidden();

    foreach ([CondominiumRole::Owner, CondominiumRole::Tenant, CondominiumRole::Guard, CondominiumRole::Accountant] as $role) {
        ($this->as)($role)->get(route('condominium.reservations.index'))->assertForbidden();
    }

    $otherAmenity = ($this->amenity)([], $this->b);
    $otherUnit = ($this->unit)('B-1', $this->b);
    $otherBlock = ($this->in)(fn () => AmenityBlock::query()->create(['amenity_id' => $otherAmenity->id, 'starts_at' => '2026-12-30 04:00:00+00', 'ends_at' => '2026-12-31 04:00:00+00', 'reason' => 'x']), $this->b);
    $other = ($this->in)(fn () => Reservation::query()->create(['amenity_id' => $otherAmenity->id, 'unit_id' => $otherUnit->id, 'starts_at' => '2026-12-29 18:00:00+00', 'ends_at' => '2026-12-29 20:00:00+00', 'status' => 'approved']), $this->b);

    ($this->as)(CondominiumRole::Admin)->post(route('condominium.reservations.cancel', $other))->assertNotFound();
    ($this->reserve)(['amenity_id' => $otherAmenity->id])->assertSessionHasErrors('amenity_id');
    ($this->reserve)(['unit_id' => $otherUnit->id])->assertSessionHasErrors('unit_id');
    ($this->as)(CondominiumRole::Admin)->delete(route('condominium.reservations.blocks.destroy', [$this->salon, $otherBlock]))->assertNotFound();
});
