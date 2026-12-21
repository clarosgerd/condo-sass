<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Reservations\Enums\ReservationStatus;
use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Models\AmenityBlock;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Reservations\Notifications\ReservationNotice;
use App\Modules\Reservations\Support\AmenityPhotos;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/*
 * RS5 (API v1): áreas, disponibilidad y reservas del residente, y el recorrido completo con la web de
 * la administración. Lunes 21/12/2026, 09:00 en La Paz.
 */

beforeEach(function () {
    Storage::fake('local');
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00', 'America/La_Paz')->utc());
    [$this->a, $this->b] = Condominium::factory()->count(2)->create(['timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => app(TenantContext::class)->run(($condominium ?? $this->a)->id, $callback);
    $this->admin = User::factory()->create();
    app(AddMember::class)->handle($this->a, $this->admin, CondominiumRole::Admin);
    $this->amenity = fn (array $overrides = [], ?Condominium $condominium = null) => ($this->in)(fn () => Amenity::query()->create([
        'name' => 'Salón', 'days' => [1, 2, 3, 4, 5, 6], 'opens_at' => '10:00', 'closes_at' => '23:00',
        'min_minutes' => 120, 'max_minutes' => 480, 'min_notice_hours' => 48, 'max_advance_days' => 30,
        'monthly_limit' => 2, 'requires_approval' => true, ...$overrides,
    ]), $condominium);
    $this->salon = ($this->amenity)();
    $this->resident = function (string $code, string $email, ?Condominium $condominium = null): array {
        $user = User::query()->where('email', $email)->first() ?? User::factory()->create(['email' => $email]);
        $unit = ($this->in)(function () use ($code, $email) {
            $unit = Unit::factory()->create(['code' => $code]);
            app(AddResident::class)->handle($unit, ['name' => 'Residente '.$code, 'email' => $email, 'relation' => 'owner']);

            return $unit;
        }, $condominium);

        return [$user, $unit];
    };
    [$this->rosa, $this->a101] = ($this->resident)('A-101', 'rosa@demo.test');
    $this->api = function (User $user, string $method, string $uri, array $data = [], ?Condominium $condominium = null): TestResponse {
        app('auth')->forgetGuards();

        return $this->withToken($user->createToken('Teléfono')->plainTextToken)
            ->json($method, '/api/v1/'.$uri, $data, ['X-Condominium-Id' => (string) ($condominium ?? $this->a)->id]);
    };
});

it('lista las áreas activas con sus reglas y la foto por URL firmada', function () {
    ($this->amenity)(['name' => 'Piscina vieja', 'is_active' => false]);
    ($this->amenity)(['name' => 'Otro condominio'], $this->b);
    ($this->in)(fn () => $this->salon->forceFill(['photo_path' => AmenityPhotos::store(UploadedFile::fake()->image('salon.jpg'), 'jpg', $this->a->id)])->save());

    $data = ($this->api)($this->rosa, 'GET', 'amenities')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Salón')
        ->assertJsonPath('data.0.schedule', 'Lun, Mar, Mié, Jue, Vie, Sáb · 10:00 a 23:00')
        ->assertJsonPath('data.0.requires_approval', true)
        ->assertJsonPath('data.0.min_notice_hours', 48)
        ->json('data.0');

    // La foto se baja sin sesión con la firma, y deja de servir al vencer.
    app('auth')->forgetGuards();
    $this->get($data['photo_url'])->assertOk();
    $this->travel(11)->minutes();
    $this->get($data['photo_url'])->assertForbidden();
});

it('la disponibilidad muestra lo ocupado sin de quién es', function () {
    ($this->in)(function () {
        Reservation::query()->create([
            'amenity_id' => $this->salon->id, 'unit_id' => $this->a101->id, 'status' => ReservationStatus::Approved, 'note' => 'Privado',
            'starts_at' => CarbonImmutable::parse('2026-12-26 18:00', 'America/La_Paz')->utc(),
            'ends_at' => CarbonImmutable::parse('2026-12-27 00:00', 'America/La_Paz')->utc(),
        ]);
        AmenityBlock::query()->create([
            'amenity_id' => $this->salon->id, 'reason' => 'Pintura',
            'starts_at' => CarbonImmutable::parse('2026-12-26 10:00', 'America/La_Paz')->utc(),
            'ends_at' => CarbonImmutable::parse('2026-12-26 12:00', 'America/La_Paz')->utc(),
        ]);
    });
    [$luis] = ($this->resident)('A-102', 'luis@demo.test');

    ($this->api)($luis, 'GET', "amenities/{$this->salon->id}/availability?date=2026-12-26")->assertOk()
        ->assertExactJson(['data' => [
            'date' => '2026-12-26', 'open' => true, 'in_range' => true, 'opens_at' => '10:00', 'closes_at' => '23:00',
            'busy' => [['start' => '10:00', 'end' => '12:00', 'kind' => 'block'], ['start' => '18:00', 'end' => '24:00', 'kind' => 'reservation']],
        ]]);
    // Domingo cerrado; más allá de la anticipación máxima.
    ($this->api)($luis, 'GET', "amenities/{$this->salon->id}/availability?date=2026-12-27")->assertJsonPath('data.open', false);
    ($this->api)($luis, 'GET', "amenities/{$this->salon->id}/availability?date=2027-02-01")->assertJsonPath('data.in_range', false);
    ($this->api)($luis, 'GET', "amenities/{$this->salon->id}/availability?date=26-12-2026")->assertUnprocessable();
    // Un área de otro condominio no existe acá.
    $other = ($this->amenity)(['name' => 'Ajeno'], $this->b);
    ($this->api)($luis, 'GET', "amenities/{$other->id}/availability")->assertNotFound();
});

it('el residente pide, ve y cancela sus reservas por la API', function () {
    $id = ($this->api)($this->rosa, 'POST', 'reservations', [
        'amenity_id' => $this->salon->id, 'unit_id' => $this->a101->id, 'date' => '2026-12-26', 'start' => '18:00', 'end' => '23:00', 'note' => 'Cumpleaños',
    ])->assertCreated()
        ->assertJsonPath('data.status', ['value' => 'pending', 'label' => 'Pendiente'])
        ->assertJsonPath('data.date', '2026-12-26')
        ->assertJsonPath('data.end', '23:00')
        ->assertJsonPath('data.ends_at', '2026-12-27T03:00:00+00:00')
        ->assertJsonPath('data.can_cancel', true)
        ->json('data.id');
    Notification::assertSentTo($this->admin, ReservationNotice::class);

    // Las reglas y las viviendas ajenas, como 422.
    [$luis, $a102] = ($this->resident)('A-102', 'luis@demo.test');
    ($this->api)($this->rosa, 'POST', 'reservations', ['amenity_id' => $this->salon->id, 'unit_id' => $a102->id, 'date' => '2026-12-28', 'start' => '18:00', 'end' => '20:00'])
        ->assertUnprocessable()->assertJsonPath('error.fields.unit_id.0', 'Elegí una de tus viviendas.');
    ($this->api)($luis, 'POST', 'reservations', ['amenity_id' => $this->salon->id, 'unit_id' => $a102->id, 'date' => '2026-12-26', 'start' => '20:00', 'end' => '22:00'])
        ->assertUnprocessable()->assertJsonPath('error.fields.starts_at.0', 'Ese horario ya no está disponible.');

    ($this->api)($this->rosa, 'GET', 'reservations')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
    ($this->api)($this->rosa, 'GET', 'reservations?scope=past')->assertOk()->assertJsonCount(0, 'data');
    ($this->api)($luis, 'GET', 'reservations')->assertOk()->assertJsonCount(0, 'data');

    ($this->api)($luis, 'DELETE', "reservations/{$id}")->assertForbidden();
    ($this->api)($this->rosa, 'DELETE', "reservations/{$id}", ['reason' => 'Se suspendió'])->assertOk()
        ->assertJsonPath('data.status.value', 'cancelled')->assertJsonPath('data.can_cancel', false);
    ($this->api)($this->rosa, 'GET', 'reservations?scope=past')->assertJsonCount(1, 'data')->assertJsonPath('data.0.decision_note', 'Se suspendió');
});

it('sin vivienda vigente no hay reservas por la API', function () {
    $owner = User::factory()->create();
    app(AddMember::class)->handle($this->a, $owner, CondominiumRole::Owner);

    ($this->api)($owner, 'GET', 'amenities')->assertForbidden();
    ($this->api)($this->admin, 'GET', 'reservations')->assertForbidden();
    // Rosa no vive en el otro condominio.
    ($this->api)($this->rosa, 'GET', 'amenities', [], $this->b)->assertForbidden();
});

it('de punta a punta: la administración arma el área, el residente pide por la app y le aprueban', function () {
    $web = fn (User $user) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->a->id]);

    // 1. La administración carga el área en la web.
    $web($this->admin)->post(route('condominium.reservations.amenities.store'), [
        'name' => 'Parrillero', 'description' => 'Dos parrillas', 'is_active' => '1', 'days' => [5, 6, 7], 'all_day' => '0',
        'opens_at' => '11:00', 'closes_at' => '22:00', 'min_minutes' => 120, 'max_minutes' => 300,
        'min_notice_hours' => 24, 'max_advance_days' => 30, 'monthly_limit' => 4, 'requires_approval' => '1',
    ])->assertSessionHasNoErrors();
    $grill = collect(($this->api)($this->rosa, 'GET', 'amenities')->assertOk()->json('data'))->firstWhere('name', 'Parrillero');
    expect($grill['schedule'])->toBe('Vie, Sáb, Dom · 11:00 a 22:00');

    // 2. El residente mira el sábado y pide por la app.
    ($this->api)($this->rosa, 'GET', "amenities/{$grill['id']}/availability?date=2026-12-26")->assertJsonPath('data.busy', []);
    $id = ($this->api)($this->rosa, 'POST', 'reservations', [
        'amenity_id' => $grill['id'], 'unit_id' => $this->a101->id, 'date' => '2026-12-26', 'start' => '12:00', 'end' => '16:00',
    ])->assertCreated()->assertJsonPath('data.status.value', 'pending')->json('data.id');
    Notification::assertSentTo($this->admin, ReservationNotice::class, fn (ReservationNotice $notice) => $notice->title === 'pedido de reserva');

    // 3. La administración lo ve pendiente en la web y lo aprueba.
    $web($this->admin)->get(route('condominium.reservations.calendar', ['area' => $grill['id']]))->assertInertia(fn ($page) => $page->where('pending', 1));
    $web($this->admin)->post(route('condominium.reservations.approve', $id))->assertSessionHasNoErrors();
    Notification::assertSentTo($this->rosa, ReservationNotice::class, fn (ReservationNotice $notice) => $notice->title === 'aprobaron tu reserva');

    // 4. El residente la ve aprobada y el horario queda ocupado para los demás.
    ($this->api)($this->rosa, 'GET', 'reservations')->assertJsonPath('data.0.status.value', 'approved');
    ($this->api)($this->rosa, 'GET', "amenities/{$grill['id']}/availability?date=2026-12-26")
        ->assertJsonPath('data.busy', [['start' => '12:00', 'end' => '16:00', 'kind' => 'reservation']]);
});
