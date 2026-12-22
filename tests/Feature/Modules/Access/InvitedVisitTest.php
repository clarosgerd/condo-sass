<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Actions\CreateVisitInvitation;
use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\RestrictedPerson;
use App\Modules\Access\Models\Visit;
use App\Modules\Access\Models\VisitInvitation;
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
 * O1 (ACC-10): la visita presenta su invitación en portería y el guardia confirma el ingreso.
 */

beforeEach(function () {
    // Sábado 19/12/2026, 10:00 en La Paz.
    $this->travelTo(CarbonImmutable::parse('2026-12-19 14:00:00', 'UTC'));

    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureDefaultAccessPoint::class)->handle($this->condominium->id);
    $this->in = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);
    $this->general = ($this->in)(fn () => AccessPoint::query()->sole());
    $this->unit = ($this->in)(fn () => Unit::factory()->create(['code' => 'A-101']));
    $this->other = ($this->in)(fn () => Unit::factory()->create(['code' => 'B-202']));
    $this->rosa = User::factory()->create(['email' => 'rosa@demo.test', 'name' => 'Rosa']);
    ($this->in)(fn () => app(AddResident::class)->handle($this->unit, ['name' => 'Rosa', 'email' => 'rosa@demo.test', 'relation' => 'owner']));

    $guard = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $guard, CondominiumRole::Guard);
    $this->guard = fn () => $this->actingAs($guard)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);

    $this->invite = fn (array $overrides = []) => ($this->in)(fn () => app(CreateVisitInvitation::class)->handle([
        'unit_id' => $this->unit->id, 'type' => 'person', 'name' => 'Lucía Fernández', 'document' => null, 'plate' => null,
        'valid_from' => CarbonImmutable::now()->subHour(), 'valid_until' => CarbonImmutable::now()->addHours(5), 'max_uses' => 1, 'instructions' => null,
        ...$overrides,
    ], $this->rosa->id));
    $this->entry = fn (VisitInvitation $invitation, array $overrides = []) => [
        'client_uuid' => (string) Str::uuid7(), 'type' => 'person', 'access_point_id' => $this->general->id, 'invitation' => $invitation->formattedCode(), ...$overrides,
    ];
    $this->find = fn (string $presented) => ($this->guard)()->postJson('/condominio/porteria/invitacion', ['invitation' => $presented]);
});

it('la encuentra por la URL del QR, el token o el código como lo escriban, sin gastarla', function () {
    $invitation = ($this->invite)(['document' => '6543210', 'instructions' => 'Estaciona en visitas']);
    $token = $invitation->token();

    foreach ([url('/visita/'.$token), 'https://otro.dominio/visita/'.$token.'?x=1', $token, $invitation->code, $invitation->formattedCode(), ' '.Str::lower(substr($invitation->code, 0, 4)).' '.substr($invitation->code, 4).' '] as $presented) {
        ($this->find)($presented)->assertOk()->assertJson(['invitation' => [
            'code' => $invitation->formattedCode(), 'name' => 'Lucía Fernández', 'document' => '6543210', 'unit_id' => $this->unit->id, 'unit' => 'A-101', 'host' => 'Rosa', 'instructions' => 'Estaciona en visitas', 'max_uses' => 1, 'uses' => 0,
        ]]);
    }

    expect(($this->in)(fn () => $invitation->fresh()->uses))->toBe(0);
});

it('explica por qué no deja entrar, y tampoco registra', function (Closure $change, string $reason) {
    $invitation = ($this->invite)();
    ($this->in)(fn () => $change->call($this, $invitation));

    ($this->find)($invitation->code)->assertUnprocessable()->assertJsonPath('errors.invitation.0', $reason);
    ($this->guard)()->post('/condominio/porteria/ingresos', ($this->entry)($invitation))->assertSessionHasErrors(['invitation' => $reason]);
    expect(($this->in)(fn () => Visit::query()->exists()))->toBeFalse();
})->with([
    'anulada' => [fn ($i) => $i->update(['revoked_at' => now()]), 'La invitación de Lucía Fernández fue anulada por quien invitó.'],
    'usada' => [fn ($i) => $i->update(['uses' => 1]), 'La invitación de Lucía Fernández ya se usó.'],
    'vencida' => [fn ($i) => $i->update(['valid_until' => now()->subMinute()]), 'La invitación de Lucía Fernández venció el 19/12/2026 09:59.'],
    'todavía no empieza' => [fn ($i) => $i->update(['valid_from' => now()->addHour()]), 'La invitación de Lucía Fernández empieza el 19/12/2026 11:00.'],
    'quien invitó se mudó' => [fn () => UnitResident::query()->update(['until' => '2026-12-18']), 'Quien invitó a Lucía Fernández ya no reside en esa unidad.'],
    'unidad desactivada' => [fn () => Unit::query()->where('code', 'A-101')->update(['is_active' => false]), 'Quien invitó a Lucía Fernández ya no reside en esa unidad.'],
]);

it('no encuentra códigos inventados ni los de otro condominio', function () {
    $foreign = Condominium::factory()->create();
    $invitation = $this->tenant->run($foreign->id, function () {
        $unit = Unit::factory()->create();
        app(AddResident::class)->handle($unit, ['name' => 'Rosa', 'email' => 'rosa@demo.test', 'relation' => 'owner']);

        return app(CreateVisitInvitation::class)->handle([
            'unit_id' => $unit->id, 'type' => 'person', 'name' => 'Ajena', 'document' => null, 'plate' => null,
            'valid_from' => CarbonImmutable::now()->subHour(), 'valid_until' => CarbonImmutable::now()->addHour(), 'max_uses' => 1, 'instructions' => null,
        ], $this->rosa->id);
    });

    foreach ([$invitation->token(), $invitation->code, 'ZZZZ-9999', 'hola', (string) $invitation->id, 'https://example.com'] as $presented) {
        ($this->find)($presented)->assertUnprocessable()->assertJsonPath('errors.invitation.0', 'No encontramos esa invitación en este condominio.');
    }

    ($this->guard)()->post('/condominio/porteria/ingresos', ($this->entry)($invitation))->assertSessionHasErrors('invitation');
    ($this->guard)()->postJson('/condominio/porteria/invitacion', ['invitation' => ['x']])->assertUnprocessable();
});

it('registra el ingreso con los datos de la invitación y gasta un uso', function () {
    $invitation = ($this->invite)(['document' => '6543210', 'plate' => '1234ABC']);

    // Manda otra unidad: vale la de la invitación.
    ($this->guard)()->post('/condominio/porteria/ingresos', ($this->entry)($invitation, ['unit_id' => $this->other->id]))
        ->assertSessionHasNoErrors()->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Ingreso de Lucía Fernández registrado.']);

    $visit = ($this->in)(fn () => Visit::query()->sole());
    expect($visit->only(['name', 'document', 'plate', 'unit_id', 'source', 'visit_invitation_id']))->toBe([
        'name' => 'Lucía Fernández', 'document' => '6543210', 'plate' => '1234ABC', 'unit_id' => $this->unit->id, 'source' => 'invitation', 'visit_invitation_id' => $invitation->id,
    ])->and(($this->in)(fn () => $invitation->fresh()->uses))->toBe(1);

    ($this->guard)()->get('/condominio/porteria')->assertInertia(fn (Assert $page) => $page->where('inside.0.invited', true));
    ($this->guard)()->post('/condominio/porteria/ingresos', ($this->entry)($invitation))->assertSessionHasErrors('invitation');
});

it('lo que anota el guardia gana sobre la invitación', function () {
    $invitation = ($this->invite)(['max_uses' => 2, 'name' => 'Cumpleaños']);

    ($this->guard)()->post('/condominio/porteria/ingresos', ($this->entry)($invitation, ['name' => 'Ana Ríos', 'document' => '111']))->assertSessionHasNoErrors();
    ($this->guard)()->post('/condominio/porteria/ingresos', ($this->entry)($invitation))->assertSessionHasNoErrors();

    expect(($this->in)(fn () => Visit::query()->orderBy('id')->pluck('name')->all()))->toBe(['Ana Ríos', 'Cumpleaños'])
        ->and(($this->in)(fn () => $invitation->fresh()->uses))->toBe(2);
});

it('el doble toque no gasta otro uso', function () {
    $invitation = ($this->invite)(['max_uses' => 5]);
    $entry = ($this->entry)($invitation);

    ($this->guard)()->post('/condominio/porteria/ingresos', $entry)->assertSessionHasNoErrors();
    ($this->guard)()->post('/condominio/porteria/ingresos', $entry)->assertInertiaFlash('toast', ['type' => 'info', 'message' => 'Ese ingreso ya estaba registrado.']);

    expect(($this->in)(fn () => $invitation->fresh()->uses))->toBe(1)
        ->and(($this->in)(fn () => Visit::query()->count()))->toBe(1);
});

it('una invitación no salta la alerta de persona restringida', function () {
    $invitation = ($this->invite)(['document' => '4455667']);
    $person = ($this->in)(fn () => RestrictedPerson::query()->create(['document' => '4455667', 'reason' => 'Daños', 'unit_id' => $this->unit->id]));

    ($this->guard)()->post('/condominio/porteria/ingresos', ($this->entry)($invitation))
        ->assertInertiaFlash('toast', ['type' => 'warning', 'message' => 'Ingreso de Lucía Fernández registrado con alerta: persona restringida.']);
    expect(($this->in)(fn () => Visit::query()->sole()->restricted_person_id))->toBe($person->id);
});

it('sin invitación sigue pidiendo el CI o el nombre', function () {
    ($this->guard)()->post('/condominio/porteria/ingresos', ['client_uuid' => (string) Str::uuid7(), 'type' => 'person', 'access_point_id' => $this->general->id])
        ->assertSessionHasErrors(['document' => 'Anotá el CI o el nombre.']);
});

it('un residente no puede buscar invitaciones como portería', function () {
    $this->actingAs($this->rosa)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id])
        ->postJson('/condominio/porteria/invitacion', ['invitation' => ($this->invite)()->code])->assertForbidden();
});
