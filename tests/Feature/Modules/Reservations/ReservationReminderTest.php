<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Enums\PaymentMethod;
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
use Illuminate\Support\Facades\Notification;

/*
 * RES-09: el comando de cada mañana recuerda el uso de mañana y el saldo y la garantía por vencer, una vez
 * por reserva. Lunes 21/12/2026 en La Paz.
 */

beforeEach(function () {
    Notification::fake();
    $this->at = fn (string $when) => $this->travelTo(CarbonImmutable::parse($when, 'America/La_Paz')->utc());
    ($this->at)('2026-12-21 09:00');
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
    $this->ask = fn (array $overrides = []) => $this->actingAs($this->rosa)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id])
        ->post(route('condominium.my-reservations.store'), [
            'amenity_id' => $this->grill->id, 'unit_id' => $this->a101->id, 'date' => '2026-12-26', 'start' => '12:00', 'end' => '15:00', ...$overrides,
        ])->assertSessionHasNoErrors();
    $this->pay = fn (int $amount) => ($this->in)(fn () => app(RegisterPayment::class)->handle([
        'unit_id' => $this->a101->id, 'method' => PaymentMethod::Transfer, 'amount' => $amount, 'paid_on' => CarbonImmutable::now('America/La_Paz')->startOfDay(),
    ], $this->admin->id));
    $this->remind = fn () => $this->artisan('reservas:recordar')->assertSuccessful();
    // Los recordatorios que recibió alguien: [título, líneas].
    $this->got = fn (User $user) => Notification::sent($user, ReservationNotice::class)
        ->filter(fn (ReservationNotice $notice) => in_array($notice->title, ['mañana tenés una reserva', 'vence el pago de tu reserva', 'una reserva de mañana sigue esperando pago'], true))
        ->map(fn (ReservationNotice $notice) => [$notice->title, $notice->lines])->values()->all();
});

it('recuerda el saldo y la garantía el día antes de que venzan y el uso el día antes, una vez cada uno', function () {
    ($this->ask)();
    ($this->pay)(20000);
    expect(($this->in)(fn () => Reservation::query()->sole()->status))->toBe(ReservationStatus::Approved);

    ($this->remind)();
    expect(($this->got)($this->rosa))->toBe([]);

    // El saldo y la garantía vencen el miércoles 23.
    ($this->at)('2026-12-22 08:00');
    ($this->remind)();
    ($this->remind)();
    expect(($this->got)($this->rosa))->toBe([[
        'vence el pago de tu reserva',
        ['Reserva de Parrillero el 26/12/2026, de 12:00 a 15:00.', 'El 23/12/2026 vence el saldo y la garantía: faltan Bs. 600,00.'],
    ]]);

    ($this->pay)(30000);
    ($this->at)('2026-12-25 08:00');
    ($this->remind)();
    ($this->remind)();
    expect(($this->got)($this->rosa)[1])->toBe([
        'mañana tenés una reserva',
        ['Te recordamos: Parrillero el 26/12/2026, de 12:00 a 15:00.', 'Falta pagar Bs. 300,00 del saldo y la garantía.'],
    ])->and(($this->got)($this->rosa))->toHaveCount(2);
    expect(($this->got)($this->admin))->toBe([]);
});

it('si mañana se usa una reserva que sigue esperando pago, avisa al residente y a la administración', function () {
    ($this->ask)(['date' => '2026-12-22']);

    $this->artisan('reservas:recordar')->expectsOutputToContain('Recordatorios de uso: 1. De pago: 0.')->assertSuccessful();

    expect(($this->got)($this->rosa))->toBe([[
        'mañana tenés una reserva',
        ['Te recordamos: Parrillero el 22/12/2026, de 12:00 a 15:00.', 'Todavía falta pagar Bs. 200,00 para confirmarla.'],
    ]]);
    expect(($this->got)($this->admin))->toBe([[
        'una reserva de mañana sigue esperando pago',
        ['A-101 tiene Parrillero el 22/12/2026, de 12:00 a 15:00.', 'No vence sola: si no pagan, podés cancelarla.'],
    ]]);
});

it('un área gratis recuerda solo el uso; lo que reservó la administración y lo cancelado no avisan', function () {
    $court = ($this->area)(['name' => 'Cancha', 'price' => 0, 'booking_amount' => 0, 'deposit' => 0, 'balance_due_days' => 0, 'refund_notice_days' => 0]);
    ($this->ask)(['amenity_id' => $court->id, 'date' => '2026-12-22', 'start' => '18:00', 'end' => '20:00']);
    ($this->ask)(['amenity_id' => $court->id, 'date' => '2026-12-22', 'start' => '11:00', 'end' => '13:00']);
    ($this->in)(fn () => Reservation::query()->where('starts_at', CarbonImmutable::parse('2026-12-22 11:00', 'America/La_Paz')->utc())->sole()
        ->forceFill(['status' => ReservationStatus::Cancelled])->save());
    ($this->in)(fn () => Reservation::query()->create([
        'amenity_id' => $court->id, 'unit_id' => $this->a101->id, 'status' => ReservationStatus::Approved, 'by_administration' => true,
        'starts_at' => CarbonImmutable::parse('2026-12-22 14:00', 'America/La_Paz')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-22 16:00', 'America/La_Paz')->utc(),
    ]));

    ($this->remind)();

    expect(($this->got)($this->rosa))->toBe([['mañana tenés una reserva', ['Te recordamos: Cancha el 22/12/2026, de 18:00 a 20:00.']]])
        ->and(($this->got)($this->admin))->toBe([]);
});
