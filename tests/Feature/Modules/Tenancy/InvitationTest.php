<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\EnsureAdministrationUnit;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Enums\ResidentRelation;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Modules\Tenancy\Models\UserInvitation;
use App\Modules\Tenancy\Notifications\CondominiumInvitation;
use App\Shared\Tenancy\CondominiumScope;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * C7: invitaciones por correo con rol y vivienda; aceptación.
 */

beforeEach(function () {
    Notification::fake();
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['name' => 'Torres del Sur']);
    $this->admin = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $this->admin, CondominiumRole::Admin);
    $this->unit = $this->tenant->run($this->condominium->id, fn () => Unit::factory()->create(['code' => 'A-101']));
});

/** Invita como administración y devuelve el enlace que llegó por correo. */
function invite(array $data): string
{
    test()->actingAs(test()->admin)->post('/condominio/invitaciones', $data)->assertRedirect('/condominio/invitaciones')->assertSessionHasNoErrors();

    $url = null;
    Notification::assertSentTo(new AnonymousNotifiable, CondominiumInvitation::class, function (CondominiumInvitation $n, array $channels, AnonymousNotifiable $notifiable) use ($data, &$url) {
        if (($notifiable->routes['mail'] ?? null) !== mb_strtolower($data['email'])) {
            return false;
        }
        $url = $n->url;

        return true;
    });

    // Lo que sigue lo hace la persona invitada, no la administración.
    app('auth')->forgetGuards();

    return parse_url((string) $url, PHP_URL_PATH);
}

function invitationRow(): UserInvitation
{
    return UserInvitation::query()->withoutGlobalScope(CondominiumScope::class)->latest('id')->firstOrFail();
}

function rolesOf(User $user, int $condominiumId): array
{
    return DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'role_id')
        ->where('model_id', $user->id)->where('model_has_roles.condominium_id', $condominiumId)
        ->orderBy('name')->pluck('name')->all();
}

it('invita a personal: manda el correo, muestra el enlace una vez y guarda solo el hash', function () {
    $this->actingAs($this->admin)->post('/condominio/invitaciones', ['email' => 'Conta@Ejemplo.bo', 'role' => 'accountant'])
        ->assertRedirect()
        ->assertInertiaFlash('invitationLink');

    $path = invite(['email' => 'otra@ejemplo.bo', 'role' => 'guard']);
    $token = basename($path);
    $row = invitationRow();

    expect($row->email)->toBe('otra@ejemplo.bo')
        ->and($row->role)->toBe(CondominiumRole::Guard)
        ->and($row->token_hash)->toBe(hash('sha256', $token))
        ->and($row->token_hash)->not->toContain($token)
        ->and($row->expires_at->isFuture())->toBeTrue()
        ->and($row->invited_by)->toBe($this->admin->id);

    $this->actingAs($this->admin)->get('/condominio/invitaciones')
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/invitations/index')
            ->has('invitations', 2)
            ->where('invitations.0.status', 'pending')
            ->missing('invitations.0.token_hash'));
});

it('propietario e inquilino llevan unidad; el personal no', function () {
    $this->actingAs($this->admin)->post('/condominio/invitaciones', ['email' => 'a@x.bo', 'role' => 'owner'])
        ->assertSessionHasErrors(['unit_id' => 'Elegí la unidad del propietario o inquilino.']);
    $this->actingAs($this->admin)->post('/condominio/invitaciones', ['email' => 'a@x.bo', 'role' => 'guard', 'unit_id' => $this->unit->id])
        ->assertSessionHasErrors('unit_id');

    $adm = app(EnsureAdministrationUnit::class)->handle($this->condominium);
    $foreign = $this->tenant->run(Condominium::factory()->create()->id, fn () => Unit::factory()->create());

    foreach ([$adm->id, $foreign->id] as $unitId) {
        $this->actingAs($this->admin)->post('/condominio/invitaciones', ['email' => 'a@x.bo', 'role' => 'tenant', 'unit_id' => $unitId])
            ->assertSessionHasErrors(['unit_id' => 'Esa unidad no está disponible.']);
    }

    expect(UserInvitation::query()->withoutGlobalScope(CondominiumScope::class)->count())->toBe(0);
});

it('no duplica una invitación pendiente al mismo correo', function () {
    invite(['email' => 'a@x.bo', 'role' => 'guard']);

    $this->actingAs($this->admin)->post('/condominio/invitaciones', ['email' => 'A@x.bo', 'role' => 'board'])
        ->assertSessionHasErrors('email');
});

it('sin cuenta: la crea desde el enlace, entra verificada con el rol y en ese condominio', function () {
    $path = invite(['email' => 'nueva@ejemplo.bo', 'role' => 'accountant']);

    $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('auth/invitation')
        ->where('mode', 'register')
        ->where('invitation.condominium', 'Torres del Sur')
        ->where('invitation.status', 'pending'));

    $this->post("{$path}/registrarme", ['name' => 'Nueva', 'password' => 'clave-segura-123', 'password_confirmation' => 'clave-segura-123'])
        ->assertRedirect('/dashboard')
        ->assertSessionHas(ResolveCondominium::SESSION_KEY, $this->condominium->id);

    $user = User::query()->where('email', 'nueva@ejemplo.bo')->sole();

    $this->assertAuthenticatedAs($user);
    expect($user->hasVerifiedEmail())->toBeTrue()
        ->and(rolesOf($user, $this->condominium->id))->toBe(['accountant'])
        ->and(invitationRow()->isAccepted())->toBeTrue();

    $this->get('/condominio/viviendas')->assertOk();
});

it('un residente invitado queda en su unidad con el rol de su relación', function () {
    $owner = User::factory()->create(['email' => 'duena@ejemplo.bo']);
    $path = invite(['email' => 'duena@ejemplo.bo', 'role' => 'owner', 'unit_id' => (string) $this->unit->id]);

    $this->actingAs($owner)->get($path)->assertInertia(fn (Assert $page) => $page->where('mode', 'accept')->where('invitation.unit', 'A-101'));
    $this->actingAs($owner)->post("{$path}/aceptar")->assertRedirect('/dashboard');

    $resident = $this->tenant->run($this->condominium->id, fn () => UnitResident::query()->sole());

    expect($resident->user_id)->toBe($owner->id)
        ->and($resident->unit_id)->toBe($this->unit->id)
        ->and($resident->relation)->toBe(ResidentRelation::Owner)
        ->and(rolesOf($owner, $this->condominium->id))->toBe(['owner'])
        ->and(Membership::query()->where('user_id', $owner->id)->sole()->status)->toBe(Membership::STATUS_ACTIVE);
});

it('con cuenta y sin sesión: pide iniciar sesión y vuelve a la invitación', function () {
    User::factory()->create(['email' => 'tiene@ejemplo.bo']);
    $path = invite(['email' => 'tiene@ejemplo.bo', 'role' => 'guard']);

    $this->get($path)
        ->assertInertia(fn (Assert $page) => $page->where('mode', 'login'))
        ->assertSessionHas('url.intended', url($path));

    $this->post("{$path}/registrarme", ['name' => 'X', 'password' => 'clave-segura-123', 'password_confirmation' => 'clave-segura-123'])
        ->assertSessionHasErrors('email');
});

it('con otra cuenta no se puede aceptar', function () {
    $path = invite(['email' => 'invitada@ejemplo.bo', 'role' => 'guard']);
    $other = User::factory()->create();

    $this->actingAs($other)->get($path)->assertInertia(fn (Assert $page) => $page->where('mode', 'mismatch'));
    $this->actingAs($other)->post("{$path}/aceptar")->assertForbidden();

    expect(rolesOf($other, $this->condominium->id))->toBe([])
        ->and(invitationRow()->isAccepted())->toBeFalse();
});

it('una invitación se usa una sola vez', function () {
    $user = User::factory()->create(['email' => 'una@ejemplo.bo']);
    $path = invite(['email' => 'una@ejemplo.bo', 'role' => 'guard']);

    $this->actingAs($user)->post("{$path}/aceptar")->assertRedirect('/dashboard');
    $this->actingAs($user)->post("{$path}/aceptar")->assertForbidden();
    $this->actingAs($user)->get($path)->assertInertia(fn (Assert $page) => $page->where('invitation.status', 'accepted'));
});

it('una invitación vencida no se acepta ni sirve para registrarse', function () {
    $path = invite(['email' => 'tarde@ejemplo.bo', 'role' => 'guard']);
    invitationRow()->forceFill(['expires_at' => now()->subMinute()])->save();

    $this->get($path)->assertInertia(fn (Assert $page) => $page->where('invitation.status', 'expired'));
    $this->post("{$path}/registrarme", ['name' => 'X', 'password' => 'clave-segura-123', 'password_confirmation' => 'clave-segura-123'])
        ->assertSessionHasErrors('invitation');

    expect(User::query()->where('email', 'tarde@ejemplo.bo')->exists())->toBeFalse();
});

it('reenviar invalida el enlace anterior y da otro plazo; revocar lo anula', function () {
    $old = invite(['email' => 'r@ejemplo.bo', 'role' => 'guard']);
    $invitation = invitationRow();
    $invitation->forceFill(['expires_at' => now()->subDay()])->save();
    Notification::fake();

    $this->actingAs($this->admin)->post("/condominio/invitaciones/{$invitation->id}/reenviar")->assertRedirect();

    $new = null;
    Notification::assertSentTo(new AnonymousNotifiable, CondominiumInvitation::class, function (CondominiumInvitation $n) use (&$new) {
        $new = parse_url($n->url, PHP_URL_PATH);

        return true;
    });

    expect($new)->not->toBe($old)
        ->and(invitationRow()->isPending())->toBeTrue();
    $this->get($old)->assertNotFound();
    $this->get((string) $new)->assertOk();

    $this->actingAs($this->admin)->delete("/condominio/invitaciones/{$invitation->id}")->assertRedirect();
    $this->get((string) $new)->assertNotFound();
});

it('un enlace inventado da 404', function () {
    $this->get('/invitaciones/'.str_repeat('x', 48))->assertNotFound();
});

it('solo la administración invita', function (CondominiumRole $role) {
    $user = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $user, $role);

    $this->actingAs($user)->get('/condominio/invitaciones')->assertForbidden();
    $this->actingAs($user)->post('/condominio/invitaciones', ['email' => 'x@x.bo', 'role' => 'admin'])->assertForbidden();
})->with([CondominiumRole::Board, CondominiumRole::Accountant, CondominiumRole::Owner]);

it('la administración de otro condominio no ve, reenvía ni revoca estas invitaciones', function () {
    invite(['email' => 'x@ejemplo.bo', 'role' => 'guard']);
    $invitation = invitationRow();

    $other = Condominium::factory()->create();
    $otherAdmin = User::factory()->create();
    app(AddMember::class)->handle($other, $otherAdmin, CondominiumRole::Admin);

    $this->actingAs($otherAdmin)->get('/condominio/invitaciones')->assertInertia(fn (Assert $page) => $page->has('invitations', 0));
    $this->actingAs($otherAdmin)->post("/condominio/invitaciones/{$invitation->id}/reenviar")->assertNotFound();
    $this->actingAs($otherAdmin)->delete("/condominio/invitaciones/{$invitation->id}")->assertNotFound();

    expect(invitationRow()->is($invitation))->toBeTrue();
});

it('el correo lleva el condominio, el rol, la unidad y el enlace', function () {
    $mail = (new CondominiumInvitation(
        condominium: 'Torres del Sur',
        role: 'Propietario',
        unit: 'A-101',
        url: 'https://ejemplo.bo/invitaciones/abc',
        expiresAt: now()->addDays(7),
    ))->toMail(new AnonymousNotifiable);

    $html = (string) $mail->render();

    expect($mail->subject)->toBe('Te invitaron a Torres del Sur')
        ->and($html)->toContain('como propietario de A-101')
        ->and($html)->toContain('https://ejemplo.bo/invitaciones/abc')
        ->and($html)->toContain(now()->addDays(7)->format('d/m/Y'));
});
