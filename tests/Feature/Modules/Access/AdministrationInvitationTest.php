<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Actions\CreateVisitInvitation;
use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
use App\Modules\Access\Enums\InvitationStatus;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\Visit;
use App\Modules\Access\Models\VisitInvitation;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Actions\EnsureAdministrationUnit;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * O3 (ACC-09): la administración ve las invitaciones vigentes e invita para cualquier unidad.
 */

beforeEach(function () {
    // Sábado 19/12/2026, 10:00 en La Paz.
    $this->travelTo(CarbonImmutable::parse('2026-12-19 14:00:00', 'UTC'));

    $this->condominium = Condominium::factory()->create(['name' => 'Torres del Sur', 'timezone' => 'America/La_Paz']);
    app(EnsureDefaultAccessPoint::class)->handle($this->condominium->id);
    $this->administration = app(EnsureAdministrationUnit::class)->handle($this->condominium);
    $this->in = fn (Closure $callback) => app(TenantContext::class)->run($this->condominium->id, $callback);
    $this->unit = ($this->in)(fn () => Unit::factory()->create(['code' => 'A-101']));

    $this->member = function (CondominiumRole $role, string $name = 'Ana') {
        $user = User::factory()->create(['name' => $name]);
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $user;
    };
    $this->as = fn (User $user) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);

    $this->admin = ($this->member)(CondominiumRole::Admin);
    $this->rosa = User::factory()->create(['email' => 'rosa@demo.test', 'name' => 'Rosa']);
    ($this->in)(fn () => app(AddResident::class)->handle($this->unit, ['name' => 'Rosa', 'email' => 'rosa@demo.test', 'relation' => 'owner']));

    $this->invite = fn (User $host, bool $byAdministration, array $overrides = []) => ($this->in)(fn () => app(CreateVisitInvitation::class)->handle([
        'unit_id' => $this->unit->id, 'type' => 'person', 'name' => 'Lucía Fernández', 'document' => null, 'plate' => null,
        'valid_from' => CarbonImmutable::now()->subHour(), 'valid_until' => CarbonImmutable::now()->addHours(5), 'max_uses' => 1, 'instructions' => null,
        ...$overrides,
    ], $host->id, $byAdministration));
    $this->form = fn (array $overrides = []) => [
        'unit_id' => $this->administration->id, 'type' => 'provider', 'name' => 'Técnico del ascensor',
        'valid_from' => '2026-12-19T09:00', 'valid_until' => '2026-12-19T20:00', 'max_uses' => 2,
        ...$overrides,
    ];
    $this->enter = fn (VisitInvitation $invitation) => ($this->as)(($this->member)(CondominiumRole::Guard, 'Guardia'))->post('/condominio/porteria/ingresos', [
        'client_uuid' => (string) Str::uuid7(), 'type' => 'provider', 'document' => '7654321',
        'access_point_id' => ($this->in)(fn () => AccessPoint::query()->value('id')), 'invitation' => $invitation->code,
    ]);
});

it('la administración invita para la unidad Administración y la visita entra', function () {
    $response = ($this->as)($this->admin)->post('/condominio/porteria/invitaciones', ($this->form)())->assertSessionHasNoErrors();

    $invitation = ($this->in)(fn () => VisitInvitation::query()->sole());
    $response->assertRedirect("/condominio/porteria/invitaciones/{$invitation->id}");
    expect($invitation->by_administration)->toBeTrue()
        ->and($invitation->host_id)->toBe($this->admin->id)
        ->and($invitation->unit_id)->toBe($this->administration->id);

    ($this->as)($this->admin)->get("/condominio/porteria/invitaciones/{$invitation->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('condominium/access/guests/show')
        ->where('share.code', $invitation->formattedCode()));

    // El invitado y el guardia leen "Administración", no el nombre de quien la cargó.
    $this->get('/visita/'.$invitation->token())->assertInertia(fn (Assert $page) => $page->where('invitation.host', 'Administración'));
    ($this->as)(($this->member)(CondominiumRole::Guard))->postJson('/condominio/porteria/invitacion', ['invitation' => $invitation->code])
        ->assertOk()->assertJsonPath('invitation.host', 'Administración');

    ($this->enter)($invitation)->assertSessionHasNoErrors();
    expect(($this->in)(fn () => Visit::query()->sole())->only(['unit_id', 'visit_invitation_id']))->toBe([
        'unit_id' => $this->administration->id, 'visit_invitation_id' => $invitation->id,
    ]);
});

it('sigue valiendo si quien la cargó se va, y deja de valer si la unidad se desactiva', function () {
    $invitation = ($this->invite)($this->admin, true, ['max_uses' => 5]);
    Membership::query()->where('user_id', $this->admin->id)->delete();
    ($this->enter)($invitation)->assertSessionHasNoErrors();

    ($this->in)(fn () => $this->unit->update(['is_active' => false]));
    ($this->enter)($invitation)->assertSessionHasErrors(['invitation' => 'La unidad a la que va Lucía Fernández está desactivada.']);
    expect($invitation->fresh()->uses)->toBe(1);
});

it('ve las vigentes de todos, sin lo que abre la puerta ni el CI', function () {
    $resident = ($this->invite)($this->rosa, false, ['document' => '6543210', 'plate' => '1234ABC']);
    $own = ($this->invite)($this->admin, true, ['name' => 'Técnico', 'unit_id' => $this->administration->id, 'valid_from' => CarbonImmutable::now()->addHour()]);
    ($this->invite)($this->rosa, false, ['name' => 'Vencida', 'valid_from' => CarbonImmutable::now()->subDays(2), 'valid_until' => CarbonImmutable::now()->subDay()]);

    ($this->as)($this->admin)->get('/condominio/porteria/invitaciones')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/access/guests/index')
            ->where('invitations.data', fn ($rows) => collect($rows)->map(fn ($row) => [$row['id'], $row['unit'], $row['host'], $row['can_open']])->all() === [
                [$resident->id, 'A-101', 'Rosa', false],
                [$own->id, 'ADM', 'Administración', true],
            ])
            ->where('units', fn ($units) => collect($units)->pluck('label')->all() === ['A-101 · Rosa', 'ADM']))
        ->assertDontSee('6543210')->assertDontSee('1234ABC')
        ->assertDontSee($resident->code)->assertDontSee($resident->formattedCode())->assertDontSee($resident->token());

    ($this->as)($this->admin)->get('/condominio/porteria/invitaciones?unit='.$this->administration->id)
        ->assertInertia(fn (Assert $page) => $page->has('invitations.data', 1)->where('invitations.data.0.id', $own->id));
    ($this->as)($this->admin)->get('/condominio/porteria/invitaciones?q=luc')
        ->assertInertia(fn (Assert $page) => $page->has('invitations.data', 1)->where('invitations.data.0.id', $resident->id));
});

it('abre y anula las de la administración, no las de los residentes', function () {
    $resident = ($this->invite)($this->rosa, false);
    ($this->as)($this->admin)->get("/condominio/porteria/invitaciones/{$resident->id}")->assertForbidden();
    ($this->as)($this->admin)->delete("/condominio/porteria/invitaciones/{$resident->id}")->assertForbidden();
    expect($resident->fresh()->revoked_at)->toBeNull();

    // Otra persona de la administración también puede.
    $own = ($this->invite)($this->admin, true);
    ($this->as)(($this->member)(CondominiumRole::Admin, 'Beto'))->delete("/condominio/porteria/invitaciones/{$own->id}")->assertRedirect('/condominio/porteria/invitaciones');
    expect($own->fresh()->status())->toBe(InvitationStatus::Revoked);
});

it('quien administra y además vive ahí no mezcla las dos', function () {
    app(AddMember::class)->handle($this->condominium, $this->rosa, CondominiumRole::Admin);
    $personal = ($this->invite)($this->rosa, false);
    $official = ($this->invite)($this->rosa, true);

    ($this->as)($this->rosa)->get('/condominio/mis-visitas')
        ->assertInertia(fn (Assert $page) => $page->has('open', 1)->where('open.0.id', $personal->id));
    ($this->as)($this->rosa)->get("/condominio/mis-visitas/{$official->id}")->assertForbidden();
    ($this->as)($this->rosa)->get("/condominio/porteria/invitaciones/{$personal->id}")->assertForbidden();
});

it('solo para unidades activas del condominio', function () {
    $inactive = ($this->in)(fn () => Unit::factory()->create(['is_active' => false]));
    $foreign = app(TenantContext::class)->run(Condominium::factory()->create()->id, fn () => Unit::factory()->create());

    foreach ([$inactive, $foreign] as $unit) {
        ($this->as)($this->admin)->post('/condominio/porteria/invitaciones', ($this->form)(['unit_id' => $unit->id]))
            ->assertSessionHasErrors(['unit_id' => 'Elegí una unidad activa.']);
    }
    expect(($this->in)(fn () => VisitInvitation::query()->exists()))->toBeFalse();
});

it('es solo para quien tiene access.manage', function (CondominiumRole $role) {
    $own = ($this->invite)($this->admin, true);
    $user = ($this->member)($role);

    ($this->as)($user)->get('/condominio/porteria/invitaciones')->assertForbidden();
    ($this->as)($user)->post('/condominio/porteria/invitaciones', ($this->form)())->assertForbidden();
    ($this->as)($user)->get("/condominio/porteria/invitaciones/{$own->id}")->assertForbidden();
    ($this->as)($user)->delete("/condominio/porteria/invitaciones/{$own->id}")->assertForbidden();
})->with([CondominiumRole::Board, CondominiumRole::Accountant, CondominiumRole::Guard, CondominiumRole::Owner]);

it('la bitácora filtra las que entraron con invitación', function () {
    ($this->enter)(($this->invite)($this->admin, true, ['name' => 'Invitada']))->assertSessionHasNoErrors();
    ($this->in)(fn () => Visit::query()->create([
        'client_uuid' => (string) Str::uuid7(), 'type' => 'person', 'name' => 'Directa', 'document' => '111',
        'entered_at' => now(), 'access_point_id' => AccessPoint::query()->value('id'),
    ]));

    foreach (['invited' => ['Invitada'], 'direct' => ['Directa'], 'otro' => ['Directa', 'Invitada']] as $origin => $names) {
        ($this->as)($this->admin)->get('/condominio/porteria/bitacora?origin='.$origin)->assertInertia(fn (Assert $page) => $page
            ->where('visits.data', fn ($rows) => collect($rows)->pluck('name')->sort()->values()->all() === $names
                && collect($rows)->every(fn ($row) => $row['invited'] === ($row['name'] === 'Invitada'))));
    }
});
