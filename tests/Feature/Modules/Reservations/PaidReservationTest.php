<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Reservations\Enums\ReservationStatus;
use App\Modules\Reservations\Models\Amenity;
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
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * RP1 (RES-08): un área se cobra por uso (reserva + saldo) y puede pedir garantía. Lo que quedaría
 * aprobado queda esperando pago, sin plazo, hasta que la administración confirma el pago. Lunes
 * 21/12/2026, 09:00 en La Paz.
 */

beforeEach(function () {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00', 'America/La_Paz')->utc());
    $this->condominium = Condominium::factory()->create(['name' => 'Torres del Sur', 'timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback) => app(TenantContext::class)->run($this->condominium->id, $callback);
    $this->admin = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $this->admin, CondominiumRole::Admin);

    $this->area = fn (array $overrides = []) => ($this->in)(fn () => Amenity::query()->create([
        'name' => 'Parrillero', 'days' => [1, 2, 3, 4, 5, 6, 7], 'opens_at' => '11:00', 'closes_at' => '22:00',
        'min_minutes' => 120, 'max_minutes' => 300, 'min_notice_hours' => 0, 'max_advance_days' => 30,
        'monthly_limit' => null, 'requires_approval' => false, 'price' => 50000, 'booking_amount' => 20000,
        'deposit' => 30000, 'balance_due_days' => 3, 'refund_notice_days' => 7, ...$overrides,
    ]));
    $this->grill = ($this->area)();

    $this->rosa = User::factory()->create(['email' => 'rosa@demo.test']);
    $this->a101 = ($this->in)(function () {
        $unit = Unit::factory()->create(['code' => 'A-101']);
        app(AddResident::class)->handle($unit, ['name' => 'Rosa', 'email' => 'rosa@demo.test', 'relation' => 'owner']);

        return $unit;
    });
    $this->as = fn (User $user) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    $this->ask = fn (array $overrides = []): TestResponse => ($this->as)($this->rosa)->post(route('condominium.my-reservations.store'), [
        'amenity_id' => $this->grill->id, 'unit_id' => $this->a101->id, 'date' => '2026-12-26', 'start' => '12:00', 'end' => '15:00', ...$overrides,
    ]);
    $this->only = fn () => ($this->in)(fn () => Reservation::query()->sole());
});

it('la administración pone el costo del área en bolivianos y se guarda en centavos', function () {
    $valid = fn (array $overrides = []) => [
        'name' => 'Salón', 'is_active' => '1', 'requires_approval' => '1', 'days' => [5, 6, 7], 'all_day' => '0',
        'opens_at' => '10:00', 'closes_at' => '23:00', 'min_minutes' => '120', 'max_minutes' => '480',
        'min_notice_hours' => '48', 'max_advance_days' => '90', 'monthly_limit' => '',
        'price' => '500,50', 'booking_amount' => '200', 'deposit' => '300', 'balance_due_days' => '3', 'refund_notice_days' => '7',
        ...$overrides,
    ];

    ($this->as)($this->admin)->post(route('condominium.reservations.amenities.store'), $valid())->assertSessionHasNoErrors();
    $salon = ($this->in)(fn () => Amenity::query()->where('name', 'Salón')->sole());
    expect([$salon->price, $salon->booking_amount, $salon->deposit, $salon->balance_due_days, $salon->refund_notice_days])
        ->toBe([50050, 20000, 30000, 3, 7]);

    ($this->as)($this->admin)->get(route('condominium.reservations.amenities.edit', $salon))
        ->assertInertia(fn (Assert $page) => $page->where('amenity.price', 50050)->where('amenity.deposit', 30000));

    // Vacío es gratis.
    ($this->as)($this->admin)->post(route('condominium.reservations.amenities.store'), $valid([
        'name' => 'Cancha', 'price' => '', 'booking_amount' => '', 'deposit' => '', 'balance_due_days' => '', 'refund_notice_days' => '',
    ]))->assertSessionHasNoErrors();
    expect(($this->in)(fn () => Amenity::query()->where('name', 'Cancha')->sole()->charges()))->toBeFalse();

    ($this->as)($this->admin)->post(route('condominium.reservations.amenities.store'), $valid(['name' => 'Piscina', 'booking_amount' => '600']))
        ->assertSessionHasErrors(['booking_amount' => 'La reserva no puede ser más que el precio de uso.']);
    ($this->as)($this->admin)->post(route('condominium.reservations.amenities.store'), $valid(['name' => 'Piscina', 'booking_amount' => '']))
        ->assertSessionHasErrors(['booking_amount' => 'Poné cuánto se paga para reservar: puede ser todo el precio.']);
    ($this->as)($this->admin)->post(route('condominium.reservations.amenities.store'), $valid(['name' => 'Piscina', 'price' => '1.500,00', 'deposit' => '-5']))
        ->assertSessionHasErrors([
            'price' => 'Escribí el monto en bolivianos, con hasta dos decimales.',
            'deposit' => 'Escribí el monto en bolivianos, con hasta dos decimales.',
        ]);

    // La base tampoco deja una reserva mayor que el precio.
    expect(fn () => ($this->area)(['name' => 'Sauna', 'price' => 100, 'booking_amount' => 200]))->toThrow(QueryException::class);
});

it('en un área que se cobra la reserva queda esperando pago, ocupa el horario y la administración confirma el pago', function () {
    ($this->ask)()->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Reserva hecha. Para confirmarla falta pagar Bs. 200,00.']);

    $reservation = ($this->only)();
    expect($reservation->status)->toBe(ReservationStatus::AwaitingPayment)
        ->and([$reservation->price, $reservation->booking_amount, $reservation->deposit, $reservation->balance_due_days, $reservation->refund_notice_days])
        ->toBe([50000, 20000, 30000, 3, 7])
        ->and($reservation->amountToConfirm())->toBe(20000);

    Notification::assertSentTo($this->admin, ReservationNotice::class, fn (ReservationNotice $notice) => $notice->title === 'reserva esperando pago'
        && $notice->lines === [
            'A-101 reservó Parrillero el 26/12/2026, de 12:00 a 15:00.',
            'Para confirmarla falta el pago de Bs. 200,00.',
            'El horario queda tomado hasta que confirmes el pago o la canceles.',
        ]
        && str_ends_with($notice->url, '/condominio/reservas?status=awaiting_payment'));

    // Ocupa el horario: nadie lo pisa, ni la administración.
    ($this->as)($this->admin)->post(route('condominium.reservations.store'), [
        'amenity_id' => $this->grill->id, 'unit_id' => $this->a101->id, 'date' => '2026-12-26', 'start' => '14:00', 'end' => '16:00',
    ])->assertSessionHasErrors(['starts_at' => 'Ese horario ya no está disponible.']);

    // Si el área cambia de precio, la reserva sigue con el suyo.
    ($this->in)(fn () => $this->grill->forceFill(['price' => 90000, 'booking_amount' => 90000])->save());

    ($this->as)($this->rosa)->get(route('condominium.my-reservations.index'))
        ->assertInertia(fn (Assert $page) => $page->where('upcoming.0.status', 'awaiting_payment')
            ->where('upcoming.0.status_label', 'Esperando pago')
            ->where('upcoming.0.amount_to_confirm', 20000)
            ->where('upcoming.0.can_cancel', true));
    ($this->as)($this->admin)->get(route('condominium.reservations.index'))
        ->assertInertia(fn (Assert $page) => $page->where('awaiting_payment', 1)->where('pending', 0));
    ($this->as)($this->admin)->get(route('condominium.reservations.index', ['status' => 'awaiting_payment']))
        ->assertInertia(fn (Assert $page) => $page->where('filters.status', 'awaiting_payment')
            ->where('reservations.data.0.price', 50000)
            ->where('statuses.2', ['value' => 'awaiting_payment', 'label' => 'Esperando pago']));

    // Sin plazo: cinco días después sigue esperando.
    $this->travel(5)->days();
    expect(($this->only)()->status)->toBe(ReservationStatus::AwaitingPayment);

    ($this->as)($this->rosa)->post(route('condominium.reservations.confirm-payment', $reservation))->assertForbidden();
    ($this->as)($this->admin)->post(route('condominium.reservations.confirm-payment', $reservation))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Pago confirmado. La reserva quedó aprobada.']);

    $confirmed = ($this->only)();
    expect($confirmed->status)->toBe(ReservationStatus::Approved)
        ->and($confirmed->payment_confirmed_by)->toBe($this->admin->id)
        ->and($confirmed->payment_confirmed_at)->not->toBeNull();
    Notification::assertSentTo($this->rosa, ReservationNotice::class, fn (ReservationNotice $notice) => $notice->title === 'confirmaron tu reserva'
        && $notice->lines === ['La administración recibió el pago de Parrillero el 26/12/2026, de 12:00 a 15:00.', 'La reserva está confirmada.']);

    ($this->as)($this->admin)->post(route('condominium.reservations.confirm-payment', $reservation))
        ->assertSessionHasErrors(['reservation' => 'Esa reserva no está esperando el pago.']);
});

it('con aprobación: primero se aprueba, después espera el pago, y el aviso dice cuánto falta', function () {
    ($this->in)(fn () => $this->grill->forceFill(['requires_approval' => true])->save());

    ($this->ask)()->assertSessionHasNoErrors();
    $reservation = ($this->only)();
    expect($reservation->status)->toBe(ReservationStatus::Pending);
    Notification::assertSentTo($this->admin, ReservationNotice::class, fn (ReservationNotice $notice) => $notice->title === 'pedido de reserva');

    ($this->as)($this->admin)->post(route('condominium.reservations.approve', $reservation))->assertSessionHasNoErrors();
    expect(($this->only)()->status)->toBe(ReservationStatus::AwaitingPayment);
    Notification::assertSentTo($this->rosa, ReservationNotice::class, fn (ReservationNotice $notice) => $notice->title === 'aprobaron tu reserva'
        && $notice->lines === [
            'La administración aprobó Parrillero el 26/12/2026, de 12:00 a 15:00.',
            'Para confirmarla falta pagar Bs. 200,00. Te avisamos cuando la administración lo reciba.',
        ]);
});

it('la residente cancela lo que espera pago y el horario queda libre', function () {
    ($this->ask)()->assertSessionHasNoErrors();
    $reservation = ($this->only)();

    ($this->as)($this->rosa)->post(route('condominium.my-reservations.cancel', $reservation))->assertSessionHasNoErrors();
    expect(($this->only)()->status)->toBe(ReservationStatus::Cancelled);

    ($this->ask)()->assertSessionHasNoErrors();
    ($this->as)($this->admin)->post(route('condominium.reservations.confirm-payment', $reservation))
        ->assertSessionHasErrors(['reservation' => 'Esa reserva no está esperando el pago.']);
});

it('lo que reserva la administración en un área paga también espera el pago, sin avisos', function () {
    ($this->as)($this->admin)->post(route('condominium.reservations.store'), [
        'amenity_id' => $this->grill->id, 'unit_id' => $this->a101->id, 'date' => '2026-12-26', 'start' => '12:00', 'end' => '14:00',
    ])->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Reserva hecha. Queda esperando el pago de Bs. 200,00.']);

    $reservation = ($this->only)();
    expect($reservation->status)->toBe(ReservationStatus::AwaitingPayment);

    ($this->as)($this->admin)->post(route('condominium.reservations.confirm-payment', $reservation))->assertSessionHasNoErrors();
    expect(($this->only)()->status)->toBe(ReservationStatus::Approved);
    Notification::assertNothingSent();
});

it('si el uso es gratis pero hay garantía, para confirmar se paga la garantía', function () {
    $pool = ($this->area)(['name' => 'Piscina', 'price' => 0, 'booking_amount' => 0, 'deposit' => 15000]);

    ($this->ask)(['amenity_id' => $pool->id])->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Reserva hecha. Para confirmarla falta pagar Bs. 150,00.']);
    expect(($this->only)()->status)->toBe(ReservationStatus::AwaitingPayment);

    // Un área gratis sin garantía se confirma sola, como siempre.
    $court = ($this->area)(['name' => 'Cancha', 'price' => 0, 'booking_amount' => 0, 'deposit' => 0]);
    ($this->ask)(['amenity_id' => $court->id])->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Reserva confirmada.']);
});

it('la app ve el costo del área y lo que falta pagar', function () {
    $api = fn (string $method, string $uri, array $data = []) => $this->withToken($this->rosa->createToken('Teléfono')->plainTextToken)
        ->json($method, '/api/v1/'.$uri, $data, ['X-Condominium-Id' => (string) $this->condominium->id]);

    $api('GET', 'amenities')->assertOk()
        ->assertJsonPath('data.0.price', 50000)
        ->assertJsonPath('data.0.booking_amount', 20000)
        ->assertJsonPath('data.0.deposit', 30000)
        ->assertJsonPath('data.0.balance_due_days', 3)
        ->assertJsonPath('data.0.refund_notice_days', 7);

    app('auth')->forgetGuards();
    $api('POST', 'reservations', ['amenity_id' => $this->grill->id, 'unit_id' => $this->a101->id, 'date' => '2026-12-26', 'start' => '12:00', 'end' => '15:00'])
        ->assertCreated()
        ->assertJsonPath('data.status', ['value' => 'awaiting_payment', 'label' => 'Esperando pago'])
        ->assertJsonPath('data.amount_to_confirm', 20000)
        ->assertJsonPath('data.deposit', 30000)
        ->assertJsonPath('data.can_cancel', true);
});

it('la administración reserva un área paga sin cobro para una asamblea, y el residente no puede', function () {
    ($this->as)($this->admin)->get(route('condominium.reservations.create'))
        ->assertInertia(fn (Assert $page) => $page->where('amenities.0.charges', true));

    ($this->as)($this->admin)->post(route('condominium.reservations.store'), [
        'amenity_id' => $this->grill->id, 'unit_id' => $this->a101->id, 'date' => '2026-12-26', 'start' => '12:00', 'end' => '14:00',
        'note' => 'Asamblea ordinaria', 'no_charge' => '1',
    ])->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Reserva hecha, sin cobro.']);

    $assembly = ($this->only)();
    expect($assembly->status)->toBe(ReservationStatus::Approved)
        ->and($assembly->no_charge)->toBeTrue()
        ->and([$assembly->price, $assembly->booking_amount, $assembly->deposit])->toBe([0, 0, 0]);
    ($this->as)($this->admin)->get(route('condominium.reservations.index'))
        ->assertInertia(fn (Assert $page) => $page->where('reservations.data.0.no_charge', true)->where('awaiting_payment', 0));

    // Para un residente el campo no cuenta: espera el pago como siempre.
    ($this->ask)(['start' => '15:00', 'end' => '18:00', 'no_charge' => '1'])->assertSessionHasNoErrors();
    $own = ($this->in)(fn () => Reservation::query()->whereKeyNot($assembly->id)->sole());
    expect($own->status)->toBe(ReservationStatus::AwaitingPayment)->and($own->no_charge)->toBeFalse()->and($own->price)->toBe(50000);
    Notification::assertNotSentTo($this->rosa, ReservationNotice::class);
});
