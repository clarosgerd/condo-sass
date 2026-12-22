<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Actions\RegisterRefund;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\LedgerDirection;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Billing\Models\PaymentAllocation;
use App\Modules\Reservations\Enums\DepositOutcome;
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
 * aprobado queda esperando pago, sin plazo. RP2: le genera los cargos a la vivienda y se confirma sola
 * cuando se paga el de la reserva. Lunes 21/12/2026, 09:00 en La Paz.
 */

beforeEach(function () {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00', 'America/La_Paz')->utc());
    $this->condominium = Condominium::factory()->create(['name' => 'Torres del Sur', 'timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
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
    $this->pay = fn (int $amount) => ($this->in)(fn () => app(RegisterPayment::class)->handle([
        'unit_id' => $this->a101->id, 'method' => PaymentMethod::Transfer, 'amount' => $amount, 'paid_on' => CarbonImmutable::now('America/La_Paz'),
    ], $this->admin->id));
    $this->charges = fn () => ($this->in)(fn () => Charge::query()->with('account')->orderBy('id')->get()
        ->map(fn (Charge $charge) => [$charge->account->code, $charge->concept, $charge->amount, $charge->due_date->toDateString(), $charge->status->value])->all());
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

    // RP2: los cargos están en la cuenta de la vivienda. La garantía va en custodia y vence con el saldo.
    expect(($this->charges)())->toBe([
        ['RESER', 'Reserva: Parrillero del 26/12/2026', 20000, '2026-12-21', 'pending'],
        ['RESER', 'Saldo: Parrillero del 26/12/2026', 30000, '2026-12-23', 'pending'],
        ['GARAN', 'Garantía: Parrillero del 26/12/2026', 30000, '2026-12-23', 'pending'],
    ]);
    expect(($this->in)(fn () => Account::query()->where('code', 'GARAN')->sole()->type))->toBe(AccountType::Custody);

    // A mano no se confirma: se registra el abono.
    ($this->as)($this->rosa)->post(route('condominium.reservations.confirm-payment', $reservation))->assertForbidden();
    ($this->as)($this->admin)->post(route('condominium.reservations.confirm-payment', $reservation))
        ->assertSessionHasErrors(['reservation' => 'Registrá el pago en Abonos: la reserva se confirma sola cuando se paga.']);

    // Pagar una parte no alcanza.
    ($this->pay)(10000);
    expect(($this->only)()->status)->toBe(ReservationStatus::AwaitingPayment);
    Notification::assertNotSentTo($this->rosa, ReservationNotice::class);

    ($this->pay)(10000);
    $confirmed = ($this->only)();
    expect($confirmed->status)->toBe(ReservationStatus::Approved)
        ->and($confirmed->payment_confirmed_by)->toBeNull()
        ->and($confirmed->payment_confirmed_at)->not->toBeNull()
        ->and(array_column(($this->charges)(), 4))->toBe(['paid', 'pending', 'pending']);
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

    ($this->pay)(20000);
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
        ->assertJsonPath('data.can_cancel', true)
        // RP3: sin pagar no pierde nada; ya cancelada, lo devuelto y lo retenido.
        ->assertJsonPath('data.cancel_preview', ['refund' => 0, 'kept' => 0, 'late' => true])
        ->assertJsonPath('data.refunded_amount', 0)
        ->assertJsonPath('data.kept_amount', 0);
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

it('con deuda vencida la vivienda no reserva un área que se cobra; la administración sí, y las gratis siguen', function () {
    ($this->in)(fn () => app(CreateCharge::class)->handle(Account::query()->where('code', 'EXPEN')->sole(), [
        'unit_id' => $this->a101->id, 'concept' => 'Expensas noviembre', 'amount' => 80000,
        'period' => CarbonImmutable::parse('2026-11-01'), 'due_date' => CarbonImmutable::parse('2026-11-10'),
    ]));

    ($this->as)($this->rosa)->get(route('condominium.my-reservations.create', ['area' => $this->grill->id]))
        ->assertInertia(fn (Assert $page) => $page->where('overdue_units', [$this->a101->id]));
    ($this->ask)()->assertSessionHasErrors(['unit_id' => 'Esta vivienda tiene deuda vencida. Para reservar un área que se cobra, primero ponete al día.']);

    $court = ($this->area)(['name' => 'Cancha', 'price' => 0, 'booking_amount' => 0, 'deposit' => 0]);
    ($this->ask)(['amenity_id' => $court->id])->assertSessionHasNoErrors();

    ($this->as)($this->admin)->post(route('condominium.reservations.store'), [
        'amenity_id' => $this->grill->id, 'unit_id' => $this->a101->id, 'date' => '2026-12-27', 'start' => '12:00', 'end' => '14:00',
    ])->assertSessionHasNoErrors();

    // Un abono cubre primero lo más viejo: Bs. 800 de expensas no confirman la reserva.
    ($this->pay)(80000);
    $paid = ($this->in)(fn () => Reservation::query()->where('amenity_id', $this->grill->id)->sole());
    expect($paid->status)->toBe(ReservationStatus::AwaitingPayment);
    ($this->pay)(20000);
    expect(($this->in)(fn () => $paid->refresh()->status))->toBe(ReservationStatus::Approved);
});

it('con saldo a favor la reserva queda confirmada al crearse', function () {
    ($this->pay)(25000);

    ($this->ask)()->assertSessionHasNoErrors();
    expect(($this->only)()->status)->toBe(ReservationStatus::Approved);
    Notification::assertSentTo($this->rosa, ReservationNotice::class, fn (ReservationNotice $notice) => $notice->title === 'confirmaron tu reserva');
});

it('al cancelar se anulan los cargos sin pagar', function () {
    ($this->ask)(['date' => '2027-01-10'])->assertSessionHasNoErrors();

    ($this->as)($this->rosa)->post(route('condominium.my-reservations.cancel', ($this->only)()))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Reserva cancelada.']);
    expect(array_column(($this->charges)(), 4))->toBe(['void', 'void', 'void'])
        ->and([($this->only)()->refunded_amount, ($this->only)()->kept_amount])->toBe([0, 0]);
    expect(($this->in)(fn () => Charge::query()->pluck('void_reason')->unique()->all()))->toBe(['Reserva cancelada']);
});

it('RP3: con anticipación se devuelve todo lo pagado: queda a favor y se reintegra desde el abono', function () {
    ($this->ask)(['date' => '2027-01-10'])->assertSessionHasNoErrors();
    $payment = ($this->pay)(80000);
    $reservation = ($this->only)();
    expect(array_column(($this->charges)(), 4))->toBe(['paid', 'paid', 'paid']);

    ($this->as)($this->rosa)->get(route('condominium.my-reservations.index'))
        ->assertInertia(fn (Assert $page) => $page->where('upcoming.0.cancel_preview', ['refund' => 80000, 'kept' => 0, 'late' => false]));

    ($this->as)($this->rosa)->post(route('condominium.my-reservations.cancel', $reservation))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Reserva cancelada. Te devolvemos Bs. 800,00.']);

    $reservation = ($this->only)();
    expect([$reservation->refunded_amount, $reservation->kept_amount])->toBe([80000, 0])
        ->and(array_column(($this->charges)(), 4))->toBe(['void', 'void', 'void'])
        ->and(($this->in)(fn () => Charge::query()->sum('paid_amount')))->toBe(0)
        ->and(($this->in)(fn () => PaymentAllocation::query()->count()))->toBe(0)
        ->and(($this->in)(fn () => $payment->refresh()->unallocated()))->toBe(80000);

    // En el libro: las cuentas de la reserva quedan en cero y la vivienda, con 800 a favor.
    $net = ($this->in)(fn () => LedgerEntry::query()->with('account')->get()
        ->groupBy(fn (LedgerEntry $entry) => $entry->account->code)
        ->map(fn ($entries) => $entries->sum(fn (LedgerEntry $entry) => $entry->direction === LedgerDirection::Debit ? $entry->amount : -$entry->amount))
        ->all());
    expect($net)->toMatchArray(['RESER' => 0, 'GARAN' => 0, 'EXPEN' => -80000]);

    Notification::assertSentTo($this->admin, ReservationNotice::class, fn (ReservationNotice $notice) => $notice->title === 'cancelaron una reserva'
        && in_array('Quedaron Bs. 800,00 a favor de A-101 para devolver: registrá el reintegro desde su abono.', $notice->lines, true)
        && str_contains($notice->url, 'unit='.$this->a101->id));

    // La administración lo devuelve en efectivo o transferencia desde el abono.
    ($this->in)(fn () => app(RegisterRefund::class)->handle($payment, [
        'method' => PaymentMethod::Transfer, 'amount' => 80000, 'refunded_on' => CarbonImmutable::now('America/La_Paz')->startOfDay(), 'reason' => 'Reserva cancelada',
    ], $this->admin->id));
    expect(($this->in)(fn () => $payment->refresh()->unallocated()))->toBe(0);
});

it('RP3: si cancela tarde una reserva confirmada, lo pagado de la reserva queda para el condominio', function () {
    ($this->ask)()->assertSessionHasNoErrors();
    ($this->pay)(80000);
    $reservation = ($this->only)();

    ($this->as)($this->rosa)->get(route('condominium.my-reservations.index'))
        ->assertInertia(fn (Assert $page) => $page->where('upcoming.0.cancel_preview', ['refund' => 60000, 'kept' => 20000, 'late' => true]));

    ($this->as)($this->rosa)->post(route('condominium.my-reservations.cancel', $reservation))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Reserva cancelada. Te devolvemos Bs. 600,00. Lo pagado de la reserva (Bs. 200,00) no se devuelve.']);

    $reservation = ($this->only)();
    expect([$reservation->refunded_amount, $reservation->kept_amount])->toBe([60000, 20000])
        ->and(array_column(($this->charges)(), 4))->toBe(['paid', 'void', 'void']);
    Notification::assertSentTo($this->admin, ReservationNotice::class, fn (ReservationNotice $notice) => in_array(
        'Lo pagado de la reserva (Bs. 200,00) queda para el condominio: canceló con menos de 7 días de anticipación.', $notice->lines, true,
    ));

    ($this->as)($this->rosa)->get(route('condominium.my-reservations.index'))
        ->assertInertia(fn (Assert $page) => $page->where('past.0.refunded_amount', 60000)->where('past.0.kept_amount', 20000));
});

it('RP3: si cancela la administración se devuelve todo, aunque sea tarde', function () {
    ($this->ask)()->assertSessionHasNoErrors();
    ($this->pay)(80000);

    ($this->as)($this->admin)->get(route('condominium.reservations.index'))
        ->assertInertia(fn (Assert $page) => $page->where('reservations.data.0.cancel_preview', ['refund' => 80000, 'kept' => 0, 'late' => true]));

    ($this->as)($this->admin)->post(route('condominium.reservations.cancel', ($this->only)()), ['reason' => 'Se inunda el parrillero'])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Reserva cancelada. Quedaron Bs. 800,00 a favor de A-101: registrá el reintegro desde su abono.']);

    expect([($this->only)()->refunded_amount, ($this->only)()->kept_amount])->toBe([80000, 0])
        ->and(array_column(($this->charges)(), 4))->toBe(['void', 'void', 'void']);
    Notification::assertSentTo($this->rosa, ReservationNotice::class, fn (ReservationNotice $notice) => in_array('Te devolvemos Bs. 800,00.', $notice->lines, true));
});

it('RP3: lo pagado de una reserva sin confirmar se devuelve aunque cancele tarde', function () {
    ($this->ask)()->assertSessionHasNoErrors();
    ($this->pay)(10000);
    expect(($this->only)()->status)->toBe(ReservationStatus::AwaitingPayment);

    ($this->as)($this->rosa)->post(route('condominium.my-reservations.cancel', ($this->only)()))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Reserva cancelada. Te devolvemos Bs. 100,00.']);
    expect([($this->only)()->refunded_amount, ($this->only)()->kept_amount])->toBe([10000, 0])
        ->and(array_column(($this->charges)(), 4))->toBe(['void', 'void', 'void']);
});

it('una reserva de antes de los cargos se sigue confirmando a mano', function () {
    $legacy = ($this->in)(fn () => Reservation::query()->create([
        'amenity_id' => $this->grill->id, 'unit_id' => $this->a101->id, 'status' => ReservationStatus::AwaitingPayment,
        'starts_at' => CarbonImmutable::parse('2026-12-26 12:00', 'America/La_Paz')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-26 14:00', 'America/La_Paz')->utc(),
        'price' => 50000, 'booking_amount' => 20000, 'by_administration' => false, 'requested_by' => $this->rosa->id,
    ]));

    ($this->as)($this->admin)->get(route('condominium.reservations.index'))
        ->assertInertia(fn (Assert $page) => $page->where('reservations.data.0.has_charges', false));
    ($this->as)($this->admin)->post(route('condominium.reservations.confirm-payment', $legacy))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Pago confirmado. La reserva quedó aprobada.']);
    $legacy = ($this->only)();
    expect($legacy->status)->toBe(ReservationStatus::Approved)->and($legacy->payment_confirmed_by)->toBe($this->admin->id);
});

it('RP4: después del uso la administración devuelve la garantía y queda a favor para el reintegro', function () {
    ($this->ask)()->assertSessionHasNoErrors();
    $payment = ($this->pay)(80000);
    $reservation = ($this->only)();

    ($this->as)($this->admin)->post(route('condominium.reservations.close-deposit', $reservation), ['outcome' => 'returned'])
        ->assertSessionHasErrors(['reservation' => 'La garantía se cierra después del uso.']);

    $this->travelTo(CarbonImmutable::parse('2026-12-27 09:00', 'America/La_Paz')->utc());
    ($this->as)($this->admin)->get(route('condominium.reservations.index', ['status' => 'deposit']))
        ->assertInertia(fn (Assert $page) => $page->where('deposits_to_close', 1)
            ->has('reservations.data', 1)->where('reservations.data.0.deposit_to_close', true));
    ($this->as)($this->rosa)->post(route('condominium.reservations.close-deposit', $reservation), ['outcome' => 'returned'])->assertForbidden();

    ($this->as)($this->admin)->post(route('condominium.reservations.close-deposit', $reservation), ['outcome' => 'returned'])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Garantía devuelta. Quedaron Bs. 300,00 a favor de A-101: registrá el reintegro desde su abono.']);

    $reservation = ($this->only)();
    expect($reservation->deposit_outcome)->toBe(DepositOutcome::Returned)
        ->and($reservation->deposit_closed_by)->toBe($this->admin->id)
        ->and(array_column(($this->charges)(), 4))->toBe(['paid', 'paid', 'void'])
        ->and(($this->in)(fn () => $payment->refresh()->unallocated()))->toBe(30000)
        ->and(($this->in)(fn () => Reservation::depositsToClose()))->toBe(0);
    Notification::assertSentTo($this->rosa, ReservationNotice::class, fn (ReservationNotice $notice) => $notice->title === 'te devuelven la garantía'
        && in_array('Te devolvemos la garantía de Bs. 300,00.', $notice->lines, true));

    ($this->as)($this->admin)->post(route('condominium.reservations.close-deposit', $reservation), ['outcome' => 'kept', 'note' => 'Otra vez'])
        ->assertSessionHasErrors(['reservation' => 'La garantía de esta reserva ya se cerró.']);
});

it('RP4: la garantía se retiene entera, solo pagada y con motivo', function () {
    ($this->ask)()->assertSessionHasNoErrors();
    ($this->pay)(50000);
    $reservation = ($this->only)();
    $this->travelTo(CarbonImmutable::parse('2026-12-27 09:00', 'America/La_Paz')->utc());

    ($this->as)($this->admin)->post(route('condominium.reservations.close-deposit', $reservation), ['outcome' => 'kept', 'note' => 'Se rompió una silla'])
        ->assertSessionHasErrors(['outcome' => 'La garantía no está pagada entera: no se puede retener.']);
    ($this->pay)(30000);
    ($this->as)($this->admin)->post(route('condominium.reservations.close-deposit', $reservation), ['outcome' => 'kept', 'note' => '  '])
        ->assertSessionHasErrors(['note' => 'Contá por qué se retiene la garantía.']);
    ($this->as)($this->admin)->post(route('condominium.reservations.close-deposit', $reservation), ['outcome' => 'partial'])
        ->assertSessionHasErrors('outcome');

    ($this->as)($this->admin)->post(route('condominium.reservations.close-deposit', $reservation), ['outcome' => 'kept', 'note' => 'Se rompió una silla'])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Garantía retenida.']);

    expect(($this->only)()->deposit_outcome)->toBe(DepositOutcome::Kept)
        ->and(array_column(($this->charges)(), 4))->toBe(['paid', 'paid', 'paid']);
    Notification::assertSentTo($this->rosa, ReservationNotice::class, fn (ReservationNotice $notice) => $notice->title === 'retuvieron la garantía de tu reserva'
        && array_slice($notice->lines, 1) === ['La administración retuvo la garantía de Bs. 300,00.', 'Motivo: Se rompió una silla']);

    ($this->as)($this->rosa)->get(route('condominium.my-reservations.index'))
        ->assertInertia(fn (Assert $page) => $page->where('past.0.deposit_outcome', 'kept')->where('past.0.deposit_note', 'Se rompió una silla'));

    $this->withToken($this->rosa->createToken('Teléfono')->plainTextToken)
        ->getJson('/api/v1/reservations?scope=past', ['X-Condominium-Id' => (string) $this->condominium->id])
        ->assertOk()
        ->assertJsonPath('data.0.deposit_outcome', ['value' => 'kept', 'label' => 'Retenida'])
        ->assertJsonPath('data.0.deposit_note', 'Se rompió una silla')
        ->assertJsonPath('data.0.charges.0.kind', 'booking')
        ->assertJsonPath('data.0.charges.1', ['kind' => 'balance', 'concept' => 'Saldo: Parrillero del 26/12/2026', 'amount' => 30000, 'paid_amount' => 30000, 'due_date' => '2026-12-23', 'status' => ['value' => 'paid', 'label' => 'Pagado']])
        ->assertJsonPath('data.0.charges.2.kind', 'deposit');
});

it('RP4: si la garantía no se pagó, devolverla anula el cargo', function () {
    ($this->ask)()->assertSessionHasNoErrors();
    ($this->pay)(50000);
    $this->travelTo(CarbonImmutable::parse('2026-12-27 09:00', 'America/La_Paz')->utc());

    ($this->as)($this->admin)->post(route('condominium.reservations.close-deposit', ($this->only)()), ['outcome' => 'returned'])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Garantía cerrada. No estaba pagada: se anuló el cargo.']);
    expect(array_column(($this->charges)(), 4))->toBe(['paid', 'paid', 'void']);
    Notification::assertSentTo($this->rosa, ReservationNotice::class, fn (ReservationNotice $notice) => in_array('La garantía quedó cerrada; no había nada pagado.', $notice->lines, true));
});
