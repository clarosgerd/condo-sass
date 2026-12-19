<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Actions\CreateVisitInvitation;
use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\Visit;
use App\Modules\Access\Models\VisitInvitation;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
 * N3 y O2 (API v1): las invitaciones del residente y su lectura en la app del guardia, con las
 * mismas reglas que la web.
 */

beforeEach(function () {
    // Sábado 19/12/2026, 10:00 en La Paz.
    $this->travelTo(CarbonImmutable::parse('2026-12-19 10:00', 'America/La_Paz'));
    [$this->a, $this->b] = Condominium::factory()->count(2)->create(['timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => app(TenantContext::class)->run(($condominium ?? $this->a)->id, $callback);

    $this->resident = function (string $email, ?Condominium $condominium = null): array {
        $user = User::query()->where('email', $email)->first() ?? User::factory()->create(['email' => $email, 'name' => Str::before($email, '@')]);
        $unit = ($this->in)(function () use ($user, $email) {
            $unit = Unit::factory()->create();
            app(AddResident::class)->handle($unit, ['name' => $user->name, 'email' => $email, 'relation' => 'owner']);

            return $unit;
        }, $condominium);

        return [$user, $unit];
    };
    [$this->rosa, $this->unit] = ($this->resident)('rosa@demo.test');

    app(EnsureDefaultAccessPoint::class)->handle($this->a->id);
    $this->guard = User::factory()->create();
    app(AddMember::class)->handle($this->a, $this->guard, CondominiumRole::Guard);

    $this->api = function (User $user, string $method, string $uri, array $data = [], ?Condominium $condominium = null): TestResponse {
        app('auth')->forgetGuards();

        return $this->withToken($user->createToken('Android')->plainTextToken)
            ->json($method, '/api/v1/'.$uri, $data, ['X-Condominium-Id' => (string) ($condominium ?? $this->a)->id]);
    };
    $this->invite = fn (array $data = [], ?User $host = null, ?Unit $unit = null, ?Condominium $condominium = null) => ($this->in)(fn () => app(CreateVisitInvitation::class)->handle([
        'unit_id' => ($unit ?? $this->unit)->id, 'type' => 'person', 'name' => 'Lucía', 'document' => null, 'plate' => null,
        'valid_from' => CarbonImmutable::now()->subHour(), 'valid_until' => CarbonImmutable::now()->addHours(3), 'max_uses' => 1, 'instructions' => null, ...$data,
    ], ($host ?? $this->rosa)->id), $condominium);
});

it('el residente invita, la ve y la anula', function () {
    $created = ($this->api)($this->rosa, 'POST', 'invitations', [
        'unit_id' => $this->unit->id, 'type' => 'delivery', 'name' => 'Pedidos Ya',
        // Con zona es ese instante; sin zona, la hora del condominio.
        'valid_from' => '2026-12-19T15:00:00Z', 'valid_until' => '2026-12-19T13:00',
    ])->assertCreated()
        ->assertJsonPath('data.status', 'scheduled')
        ->assertJsonPath('data.valid_from', '2026-12-19T15:00:00+00:00')
        ->assertJsonPath('data.valid_until', '2026-12-19T17:00:00+00:00')
        ->assertJsonPath('data.max_uses', 1)
        ->json('data');

    $this->get($created['share']['url'])->assertOk();
    ($this->api)($this->rosa, 'GET', "invitations/{$created['id']}")->assertOk()->assertJsonPath('data.share.code', $created['share']['code']);
    ($this->api)($this->rosa, 'DELETE', "invitations/{$created['id']}")->assertOk()->assertJsonPath('data.status', 'revoked')->assertJsonPath('data.share', null);
    ($this->api)($this->rosa, 'DELETE', "invitations/{$created['id']}")->assertOk()->assertJsonPath('data.status', 'revoked');
});

it('lista las mías por páginas y filtra las que sirven', function () {
    [$beto, $other] = ($this->resident)('beto@demo.test');
    ($this->invite)(host: $beto, unit: $other);
    $used = ($this->invite)();
    ($this->in)(fn () => $used->update(['uses' => 1]));
    $open = ($this->invite)();

    $page = ($this->api)($this->rosa, 'GET', 'invitations?limit=1')->assertOk()->assertJsonPath('data.*.id', [$open->id]);
    ($this->api)($this->rosa, 'GET', 'invitations?limit=1&cursor='.$page->json('meta.next_cursor'))->assertJsonPath('data.*.id', [$used->id]);
    ($this->api)($this->rosa, 'GET', 'invitations?open=1')->assertJsonPath('data.*.id', [$open->id]);
});

it('valida como la web, con el formato de error de la API', function () {
    ($this->api)($this->rosa, 'POST', 'invitations', ['unit_id' => 0, 'type' => 'person', 'name' => 'X', 'valid_from' => '2026-12-19T12:00', 'valid_until' => '2026-12-19T11:00'])
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonPath('error.fields.unit_id.0', 'Elegí una de tus unidades.');
});

it('cada uno accede solo a las suyas y solo en su condominio', function () {
    [$beto] = ($this->resident)('beto@demo.test');
    [, $foreignUnit] = ($this->resident)('rosa@demo.test', $this->b);
    $mine = ($this->invite)();
    $foreign = ($this->invite)(unit: $foreignUnit, condominium: $this->b);

    foreach (['GET', 'DELETE'] as $method) {
        ($this->api)($beto, $method, "invitations/{$mine->id}")->assertForbidden();
        ($this->api)($this->rosa, $method, "invitations/{$foreign->id}")->assertNotFound();
    }

    ($this->api)($this->rosa, 'GET', 'invitations')->assertJsonPath('data.*.id', [$mine->id]);
    ($this->api)($this->guard, 'GET', 'invitations')->assertForbidden();
    ($this->api)($this->guard, 'POST', 'invitations')->assertForbidden();
});

it('el guardia la lee sin gastarla y confirma el ingreso', function () {
    $invitation = ($this->invite)(['document' => '6543210']);
    $url = route('visits.invitation', $invitation->token());

    foreach ([$url, $invitation->code] as $presented) {
        ($this->api)($this->guard, 'POST', 'guard/scan', ['invitation' => $presented])->assertOk()
            ->assertJsonPath('data.name', 'Lucía')->assertJsonPath('data.host', 'rosa')
            ->assertJsonPath('data.unit_id', $this->unit->id)->assertJsonPath('data.uses', 0);
    }

    $entry = ['client_uuid' => (string) Str::uuid7(), 'type' => 'person', 'access_point_id' => ($this->in)(fn () => AccessPoint::query()->value('id')), 'invitation' => $url];
    $id = ($this->api)($this->guard, 'POST', 'guard/visits', $entry)->assertCreated()
        ->assertJsonPath('data.source', 'invitation')->assertJsonPath('data.document', '6543210')->assertJsonPath('data.unit_id', $this->unit->id)->json('data.id');

    // El reintento de la app devuelve la misma visita, aunque la invitación ya se haya usado.
    ($this->api)($this->guard, 'POST', 'guard/visits', $entry)->assertOk()->assertJsonPath('data.id', $id);
    expect(($this->in)(fn () => $invitation->fresh()->uses))->toBe(1);

    ($this->api)($this->guard, 'POST', 'guard/scan', ['invitation' => $url])->assertStatus(422)
        ->assertJsonPath('error.fields.invitation.0', 'La invitación de Lucía ya se usó.');
    ($this->api)($this->guard, 'POST', 'guard/visits', [...$entry, 'client_uuid' => (string) Str::uuid7()])->assertStatus(422);
    expect(($this->in)(fn () => Visit::query()->count()))->toBe(1);
});

it('da las que sirven hoy para reconocerlas sin conexión, sin el token', function () {
    $now = ($this->invite)();
    $tonight = ($this->invite)(['valid_from' => CarbonImmutable::parse('2026-12-19 23:00', 'America/La_Paz')->utc(), 'valid_until' => CarbonImmutable::parse('2026-12-20 02:00', 'America/La_Paz')->utc()]);
    ($this->invite)(['valid_from' => CarbonImmutable::parse('2026-12-20 00:30', 'America/La_Paz')->utc(), 'valid_until' => CarbonImmutable::parse('2026-12-20 02:00', 'America/La_Paz')->utc()]);
    $revoked = ($this->invite)();
    ($this->in)(fn () => $revoked->update(['revoked_at' => now()]));
    [$beto, $unit] = ($this->resident)('beto@demo.test');
    ($this->invite)(host: $beto, unit: $unit);
    ($this->in)(fn () => UnitResident::query()->where('user_id', $beto->id)->update(['until' => '2026-12-18']));
    [, $foreignUnit] = ($this->resident)('rosa@demo.test', $this->b);
    ($this->invite)(unit: $foreignUnit, condominium: $this->b);

    $response = ($this->api)($this->guard, 'GET', 'guard/invitations/today')->assertOk()
        ->assertJsonPath('data.*.code', [$now->formattedCode(), $tonight->formattedCode()])
        ->assertJsonPath('data.0.token_hash', hash('sha256', $now->token()));

    expect($response->getContent())->not->toContain($now->token());
});

it('las rutas del guardia son solo para quien registra ingresos', function () {
    ($this->api)($this->rosa, 'POST', 'guard/scan', ['invitation' => ($this->invite)()->code])->assertForbidden();
    ($this->api)($this->rosa, 'GET', 'guard/invitations/today')->assertForbidden();
    expect(($this->in)(fn () => VisitInvitation::query()->count()))->toBe(1);
});
