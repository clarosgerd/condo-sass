<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Reservations\Enums\ReservationStatus;
use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Models\AmenityBlock;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Reservations\Notifications\ReservationNotice;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * RS4 (RES-04, RES-05): el residente pide para su vivienda, la administración aprueba o rechaza, y los
 * avisos van a la otra parte. Lunes 21/12/2026, 09:00 en La Paz.
 */

beforeEach(function () {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00', 'America/La_Paz')->utc());
    $this->condominium = Condominium::factory()->create(['name' => 'Torres del Sur', 'timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback) => app(TenantContext::class)->run($this->condominium->id, $callback);
    $this->admin = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $this->admin, CondominiumRole::Admin);
    $this->board = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $this->board, CondominiumRole::Board);

    $this->salon = ($this->in)(fn () => Amenity::query()->create([
        'name' => 'Salón', 'days' => [1, 2, 3, 4, 5, 6, 7], 'opens_at' => '10:00', 'closes_at' => '23:00',
        'min_minutes' => 120, 'max_minutes' => 480, 'min_notice_hours' => 48, 'max_advance_days' => 90,
        'monthly_limit' => 1, 'requires_approval' => true,
    ]));
    $this->grill = ($this->in)(fn () => Amenity::query()->create([
        'name' => 'Parrillero', 'days' => [1, 2, 3, 4, 5, 6, 7], 'opens_at' => '11:00', 'closes_at' => '22:00',
        'min_minutes' => 120, 'max_minutes' => 300, 'min_notice_hours' => 0, 'max_advance_days' => 30,
        'monthly_limit' => null, 'requires_approval' => false,
    ]));
    $this->resident = function (string $code, string $email): array {
        $user = User::factory()->create(['email' => $email]);
        $unit = ($this->in)(function () use ($code, $email) {
            $unit = Unit::factory()->create(['code' => $code]);
            app(AddResident::class)->handle($unit, ['name' => 'Residente '.$code, 'email' => $email, 'relation' => 'owner']);

            return $unit;
        });

        return [$user, $unit];
    };
    [$this->rosa, $this->a101] = ($this->resident)('A-101', 'rosa@demo.test');
    [$this->luis, $this->a102] = ($this->resident)('A-102', 'luis@demo.test');
    $this->as = fn (User $user) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    $this->ask = fn (User $user, array $overrides = []) => ($this->as)($user)->post(route('condominium.my-reservations.store'), [
        'amenity_id' => $this->salon->id, 'unit_id' => $this->a101->id, 'date' => '2026-12-26', 'start' => '18:00', 'end' => '23:00', ...$overrides,
    ]);
    $this->only = fn () => ($this->in)(fn () => Reservation::query()->sole());
});

it('el residente pide para su vivienda: queda pendiente, ocupa el horario y avisa a la administración', function () {
    ($this->ask)($this->rosa, ['note' => 'Cumpleaños'])
        ->assertRedirect(route('condominium.my-reservations.index'))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Pedido enviado. El horario queda tomado y te avisamos cuando la administración responda.']);

    $pending = ($this->only)();
    expect($pending->status)->toBe(ReservationStatus::Pending)
        ->and($pending->by_administration)->toBeFalse()
        ->and($pending->requested_by)->toBe($this->rosa->id)
        ->and($pending->decided_at)->toBeNull();

    Notification::assertSentTo($this->admin, ReservationNotice::class, fn (ReservationNotice $notice) => $notice->title === 'pedido de reserva'
        && $notice->lines[0] === 'A-101 pidió Salón el 26/12/2026, de 18:00 a 23:00.'
        && $notice->lines[1] === 'Nota: «Cumpleaños»'
        && str_ends_with($notice->url, '/condominio/reservas?status=pending'));
    Notification::assertNotSentTo([$this->rosa, $this->board], ReservationNotice::class);

    // El vecino ve el horario ocupado, sin de quién es, y no puede pisarlo.
    ($this->as)($this->luis)->get(route('condominium.my-reservations.create', ['area' => $this->salon->id, 'fecha' => '2026-12-26']))
        ->assertInertia(fn (Assert $page) => $page->component('condominium/my-reservations/form')
            ->where('busy', [['start' => '18:00', 'end' => '23:00', 'kind' => 'reservation']])
            ->where('units', fn ($units) => collect($units)->pluck('code')->all() === ['A-102']));
    ($this->ask)($this->luis, ['unit_id' => $this->a102->id, 'start' => '20:00', 'end' => '23:00'])
        ->assertSessionHasErrors(['starts_at' => 'Ese horario ya no está disponible.']);

    // La administración lo ve en la lista y en el aviso de pendientes.
    ($this->as)($this->admin)->get(route('condominium.reservations.index', ['status' => 'pending']))
        ->assertInertia(fn (Assert $page) => $page->where('pending', 1)
            ->where('reservations.data.0.requester', $this->rosa->name));
});

it('en un área sin aprobación queda confirmada y no avisa a nadie', function () {
    ($this->ask)($this->rosa, ['amenity_id' => $this->grill->id, 'date' => '2026-12-21', 'start' => '12:00', 'end' => '14:00'])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Reserva confirmada.']);

    expect(($this->only)()->status)->toBe(ReservationStatus::Approved);
    Notification::assertNothingSent();
});

it('el residente solo pide para su vivienda y con todas las reglas del área', function () {
    ($this->ask)($this->rosa, ['unit_id' => $this->a102->id])->assertSessionHasErrors(['unit_id' => 'Elegí una de tus viviendas.']);
    // Mañana: el salón pide 48 horas de anticipación (la administración no la tiene).
    ($this->ask)($this->rosa, ['date' => '2026-12-22'])->assertSessionHasErrors('starts_at');
    // Encima de un bloqueo.
    ($this->in)(fn () => AmenityBlock::query()->create([
        'amenity_id' => $this->salon->id, 'reason' => 'Pintura',
        'starts_at' => CarbonImmutable::parse('2026-12-27 00:00', 'America/La_Paz')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-28 00:00', 'America/La_Paz')->utc(),
    ]));
    ($this->ask)($this->rosa, ['date' => '2026-12-27'])->assertSessionHasErrors('starts_at');

    // Una por mes: la segunda de diciembre no pasa, aunque la primera esté pendiente.
    ($this->ask)($this->rosa)->assertSessionHasNoErrors();
    ($this->ask)($this->rosa, ['date' => '2026-12-29'])->assertSessionHasErrors('starts_at');
    expect(($this->in)(fn () => Reservation::query()->count()))->toBe(1);
});

it('la administración aprueba o rechaza con motivo, y le avisa al residente', function () {
    ($this->ask)($this->rosa);
    $first = ($this->only)();

    ($this->as)($this->admin)->post(route('condominium.reservations.approve', $first))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Pedido aprobado. Le avisamos al residente.']);
    expect($first->refresh()->status)->toBe(ReservationStatus::Approved)
        ->and($first->decided_by)->toBe($this->admin->id);
    Notification::assertSentTo($this->rosa, ReservationNotice::class, fn (ReservationNotice $notice) => $notice->title === 'aprobaron tu reserva'
        && $notice->lines === ['La administración aprobó Salón el 26/12/2026, de 18:00 a 23:00.']
        && str_ends_with($notice->url, '/condominio/mis-reservas'));

    // Ya respondido: no se decide de nuevo.
    ($this->as)($this->admin)->post(route('condominium.reservations.reject', $first), ['note' => 'Otra vez'])
        ->assertSessionHasErrors(['reservation' => 'Ese pedido ya tiene respuesta.']);

    // Rechazar pide motivo, libera el horario y le llega el motivo.
    ($this->ask)($this->luis, ['unit_id' => $this->a102->id, 'date' => '2026-12-30']);
    $second = ($this->in)(fn () => Reservation::query()->where('unit_id', $this->a102->id)->sole());
    ($this->as)($this->admin)->post(route('condominium.reservations.reject', $second), ['note' => ''])->assertSessionHasErrors('note');
    ($this->as)($this->admin)->post(route('condominium.reservations.reject', $second), ['note' => 'Ese día se pinta el salón'])->assertSessionHasNoErrors();
    expect($second->refresh()->status)->toBe(ReservationStatus::Rejected)
        ->and($second->decision_note)->toBe('Ese día se pinta el salón');
    Notification::assertSentTo($this->luis, ReservationNotice::class, fn (ReservationNotice $notice) => $notice->title === 'no aprobaron tu reserva'
        && $notice->lines[1] === 'Motivo: Ese día se pinta el salón');
    ($this->ask)($this->rosa, ['date' => '2027-01-02', 'start' => '18:00', 'end' => '20:00'])->assertSessionHasNoErrors();

    // El directorio y los residentes no deciden.
    $third = ($this->in)(fn () => Reservation::query()->where('status', ReservationStatus::Pending)->sole());
    ($this->as)($this->board)->post(route('condominium.reservations.approve', $third))->assertForbidden();
    ($this->as)($this->rosa)->post(route('condominium.reservations.approve', $third))->assertForbidden();
});

it('un pedido cuyo horario ya empezó no se aprueba, solo se rechaza', function () {
    ($this->ask)($this->rosa);
    $pending = ($this->only)();
    $this->travelTo(CarbonImmutable::parse('2026-12-26 19:00', 'America/La_Paz')->utc());

    ($this->as)($this->admin)->post(route('condominium.reservations.approve', $pending))
        ->assertSessionHasErrors(['reservation' => 'Ese horario ya empezó: el pedido solo se puede rechazar.']);
    ($this->as)($this->admin)->post(route('condominium.reservations.reject', $pending), ['note' => 'Quedó sin respuesta'])->assertSessionHasNoErrors();
});

it('el residente cancela lo que pidió y avisa; la administración cancela y le avisa a él', function () {
    ($this->ask)($this->rosa);
    $mine = ($this->only)();

    // Otro residente no cancela lo ajeno.
    ($this->as)($this->luis)->post(route('condominium.my-reservations.cancel', $mine))->assertForbidden();

    ($this->as)($this->rosa)->get(route('condominium.my-reservations.index'))
        ->assertInertia(fn (Assert $page) => $page->component('condominium/my-reservations/index')
            ->has('upcoming', 1)
            ->where('upcoming.0.can_cancel', true)
            ->where('upcoming.0.unit', 'A-101')
            ->has('amenities', 2));
    ($this->as)($this->rosa)->post(route('condominium.my-reservations.cancel', $mine), ['reason' => 'Se suspendió'])
        ->assertSessionHasNoErrors();
    expect($mine->refresh()->status)->toBe(ReservationStatus::Cancelled);
    Notification::assertSentTo($this->admin, ReservationNotice::class, fn (ReservationNotice $notice) => $notice->title === 'cancelaron una reserva'
        && $notice->lines[0] === 'A-101 canceló Salón el 26/12/2026, de 18:00 a 23:00.');

    ($this->ask)($this->luis, ['unit_id' => $this->a102->id, 'amenity_id' => $this->grill->id, 'date' => '2026-12-23', 'start' => '12:00', 'end' => '14:00']);
    $grill = ($this->in)(fn () => Reservation::query()->where('amenity_id', $this->grill->id)->sole());
    ($this->as)($this->admin)->post(route('condominium.reservations.cancel', $grill), ['reason' => 'Corte de gas'])->assertSessionHasNoErrors();
    Notification::assertSentTo($this->luis, ReservationNotice::class, fn (ReservationNotice $notice) => $notice->title === 'cancelaron tu reserva'
        && $notice->lines === ['La administración canceló Parrillero el 23/12/2026, de 12:00 a 14:00.', 'Motivo: Corte de gas']);

    // Lo que reservó la administración no avisa al cancelarse.
    Notification::fake();
    ($this->as)($this->admin)->post(route('condominium.reservations.store'), [
        'amenity_id' => $this->grill->id, 'unit_id' => $this->a101->id, 'date' => '2026-12-24', 'start' => '12:00', 'end' => '14:00',
    ])->assertSessionHasNoErrors();
    $byAdmin = ($this->in)(fn () => Reservation::query()->where('by_administration', true)->sole());
    ($this->as)($this->admin)->post(route('condominium.reservations.cancel', $byAdmin))->assertSessionHasNoErrors();
    Notification::assertNothingSent();
    // Ni el residente la cancela desde "Mis reservas".
    ($this->as)($this->rosa)->post(route('condominium.my-reservations.cancel', $byAdmin))->assertForbidden();
});

it('"Mis reservas" es para residentes con vivienda vigente', function () {
    $owner = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $owner, CondominiumRole::Owner);

    ($this->as)($owner)->get(route('condominium.my-reservations.index'))->assertForbidden();
    ($this->as)($this->board)->get(route('condominium.my-reservations.index'))->assertForbidden();
    ($this->as)($this->admin)->get(route('condominium.my-reservations.index'))->assertForbidden();
    ($this->as)($this->rosa)->get(route('condominium.my-reservations.index'))->assertOk();
    ($this->as)($this->rosa)->get(route('condominium.reservations.index'))->assertForbidden();
});
