<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
use App\Modules\Access\Actions\RegisterExits;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\Visit;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * K3 (ACC-03, ACC-08): salidas, de a una o masivas.
 */

beforeEach(function () {
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create();
    app(EnsureDefaultAccessPoint::class)->handle($this->condominium->id);
    $this->in = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    $this->guard = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $this->guard, CondominiumRole::Guard);
    $this->asGuard = fn () => $this->actingAs($this->guard)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);

    $this->visit = fn (string $document, ?CarbonImmutable $exitedAt = null) => ($this->in)(fn () => Visit::query()->create([
        'client_uuid' => (string) Str::uuid7(), 'document' => $document, 'entered_at' => now()->subHour(),
        'exited_at' => $exitedAt, 'access_point_id' => AccessPoint::query()->sole()->id,
    ]));
});

it('registra la salida de una visita con la hora y quién la marcó', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-18 17:00', 'America/La_Paz'));
    $visit = ($this->visit)('5123456');

    ($this->asGuard)()->post('/condominio/porteria/salidas', ['visit_ids' => [$visit->id]])
        ->assertRedirect('/condominio/porteria')
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Salida registrada.']);

    $visit->refresh();
    expect($visit->exited_at?->equalTo(now()))->toBeTrue()
        ->and($visit->exited_by)->toBe($this->guard->id);

    $events = DB::table('activity_log')->where('subject_type', $visit->getMorphClass())->where('subject_id', $visit->id)->orderBy('id')->pluck('event')->all();
    expect($events)->toBe(['created', 'updated']);
});

it('registra varias salidas a la vez y deja como está la que ya había salido', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-18 17:00', 'America/La_Paz'));
    // En UTC: Eloquent guarda los dígitos sin convertir la zona.
    $earlier = CarbonImmutable::parse('2026-12-18 16:30', 'America/La_Paz')->utc();
    $a = ($this->visit)('A');
    $b = ($this->visit)('B');
    $gone = ($this->visit)('C', $earlier);
    $stays = ($this->visit)('D');

    ($this->asGuard)()->post('/condominio/porteria/salidas', ['visit_ids' => [$a->id, $b->id, $gone->id]])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => '2 salidas registradas.']);

    expect($a->fresh()?->exited_at?->equalTo(now()))->toBeTrue()
        ->and($b->fresh()?->exited_at?->equalTo(now()))->toBeTrue()
        ->and($gone->fresh()?->exited_at?->equalTo($earlier))->toBeTrue()
        ->and($stays->fresh()?->exited_at)->toBeNull();
});

it('una salida repetida se ignora', function () {
    $visit = ($this->visit)('5123456');

    ($this->asGuard)()->post('/condominio/porteria/salidas', ['visit_ids' => [$visit->id]]);
    $first = $visit->fresh()?->exited_at;

    $this->travel(5)->minutes();
    ($this->asGuard)()->post('/condominio/porteria/salidas', ['visit_ids' => [$visit->id]])
        ->assertInertiaFlash('toast', ['type' => 'info', 'message' => 'Esas visitas ya tenían la salida registrada.']);

    expect($visit->fresh()?->exited_at?->equalTo($first))->toBeTrue();
});

it('la salida nunca queda antes que el ingreso', function () {
    // Un ingreso con la hora un poco adelantada (por ejemplo, de otro servidor) no rompe el check.
    $visit = ($this->in)(fn () => Visit::query()->create([
        'client_uuid' => (string) Str::uuid7(), 'document' => 'X', 'entered_at' => now()->addSeconds(30),
        'access_point_id' => AccessPoint::query()->sole()->id,
    ]));

    expect(($this->in)(fn () => app(RegisterExits::class)->handle([$visit->id], null)))->toBe(1)
        ->and($visit->fresh()?->exited_at?->equalTo($visit->entered_at))->toBeTrue();
});

it('no se registra la salida de visitas de otro condominio', function () {
    $other = Condominium::factory()->create();
    app(EnsureDefaultAccessPoint::class)->handle($other->id);
    $foreign = $this->tenant->run($other->id, fn () => Visit::query()->create([
        'client_uuid' => (string) Str::uuid7(), 'document' => 'OTRO', 'entered_at' => now(),
        'access_point_id' => AccessPoint::query()->sole()->id,
    ]));

    ($this->asGuard)()->post('/condominio/porteria/salidas', ['visit_ids' => [$foreign->id]])
        ->assertSessionHasErrors(['visit_ids.0' => 'Una de las visitas no es de este condominio.']);
    ($this->asGuard)()->post('/condominio/porteria/salidas', ['visit_ids' => []])
        ->assertSessionHasErrors(['visit_ids' => 'Elegí al menos una visita.']);

    expect($this->tenant->run($other->id, fn () => $foreign->fresh()?->exited_at))->toBeNull();
});

it('solo quien tiene access.register registra salidas', function (CondominiumRole $role) {
    $visit = ($this->visit)('5123456');
    $user = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $user, $role);

    $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id])
        ->post('/condominio/porteria/salidas', ['visit_ids' => [$visit->id]])->assertForbidden();

    expect($visit->fresh()?->exited_at)->toBeNull();
})->with([CondominiumRole::Board, CondominiumRole::Accountant, CondominiumRole::Owner]);
