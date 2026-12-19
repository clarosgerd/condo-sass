<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Enums\InvitationStatus;
use App\Modules\Access\Models\VisitInvitation;
use App\Modules\Access\Support\InvitationToken;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Actions\DeleteUnit;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * N1 y N2 (ACC-09, ACC-13): el residente invita a sus visitas y comparte el QR; el invitado lo abre
 * sin cuenta.
 */

beforeEach(function () {
    // Sábado 19/12/2026, 10:00 en La Paz.
    $this->travelTo(CarbonImmutable::parse('2026-12-19 14:00:00', 'UTC'));

    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['name' => 'Torres del Sur', 'timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);
    $this->unit = ($this->in)(fn () => Unit::factory()->create(['code' => 'A-101']));
    $this->other = ($this->in)(fn () => Unit::factory()->create(['code' => 'B-202']));

    $this->resident = function (string $email, Unit $unit, string $relation = 'owner') {
        $user = User::query()->where('email', $email)->first() ?? User::factory()->create(['email' => $email, 'name' => Str::before($email, '@')]);
        ($this->in)(fn () => app(AddResident::class)->handle($unit, ['name' => $user->name, 'email' => $email, 'relation' => $relation]));

        return $user;
    };
    $this->as = fn (User $user) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);

    $this->rosa = ($this->resident)('rosa@demo.test', $this->unit);
    $this->data = fn (array $overrides = []) => [
        'unit_id' => $this->unit->id, 'type' => 'person', 'name' => 'Lucía Fernández',
        'valid_from' => '2026-12-19T15:00', 'valid_until' => '2026-12-19T20:00', 'max_uses' => 1,
        ...$overrides,
    ];
    $this->invitation = fn (array $overrides = []) => ($this->in)(fn () => VisitInvitation::query()->create([
        'public_id' => (string) Str::uuid(), 'code' => Str::upper(Str::random(8)), 'unit_id' => $this->unit->id, 'host_id' => $this->rosa->id,
        'name' => 'Lucía Fernández', 'valid_from' => now()->subHour(), 'valid_until' => now()->addHours(5),
        ...$overrides,
    ]));
});

it('el residente invita con la hora del condominio y recibe el QR y el código', function () {
    $response = ($this->as)($this->rosa)->post('/condominio/mis-visitas', ($this->data)([
        'name' => '  Lucía   Fernández ', 'document' => ' 65 432-1k ', 'plate' => '1234 abc', 'instructions' => '  Tocar el timbre 2 ',
    ]))->assertSessionHasNoErrors();

    $invitation = ($this->in)(fn () => VisitInvitation::query()->sole());
    $response->assertRedirect("/condominio/mis-visitas/{$invitation->id}");

    expect($invitation->name)->toBe('Lucía Fernández')
        ->and($invitation->document)->toBe('65432-1K')
        ->and($invitation->plate)->toBe('1234ABC')
        ->and($invitation->instructions)->toBe('Tocar el timbre 2')
        ->and($invitation->host_id)->toBe($this->rosa->id)
        ->and($invitation->valid_from->utc()->toDateTimeString())->toBe('2026-12-19 19:00:00')
        ->and($invitation->valid_until->utc()->toDateTimeString())->toBe('2026-12-20 00:00:00')
        ->and($invitation->code)->toMatch('/^[2-9A-HJKMNP-Z]{8}$/')
        ->and($invitation->status())->toBe(InvitationStatus::Scheduled);

    ($this->as)($this->rosa)->get("/condominio/mis-visitas/{$invitation->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('condominium/access/invitations/show')
        ->where('invitation.unit', 'A-101')
        ->where('condominium', 'Torres del Sur')
        ->where('share.url', url('/visita/'.$invitation->token()))
        ->where('share.code', $invitation->formattedCode())
        ->where('share.qr', fn (string $qr) => str_starts_with($qr, 'data:image/svg+xml;base64,')));
});

it('la lista separa las vigentes de las terminadas', function () {
    $active = ($this->invitation)();
    $party = ($this->invitation)(['valid_from' => now()->addDay(), 'valid_until' => now()->addDays(2), 'max_uses' => 20]);
    ($this->invitation)(['valid_from' => now()->subDays(2), 'valid_until' => now()->subDay()]);
    ($this->invitation)(['uses' => 1]);
    ($this->invitation)(['revoked_at' => now()]);

    ($this->as)($this->rosa)->get('/condominio/mis-visitas')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('condominium/access/invitations/index')
        ->where('open', fn ($rows) => collect($rows)->pluck('status', 'id')->all() === [$active->id => 'active', $party->id => 'scheduled'])
        ->where('past', fn ($rows) => collect($rows)->pluck('status')->sort()->values()->all() === ['expired', 'revoked', 'used'])
        ->where('units', [['value' => $this->unit->id, 'label' => 'A-101']])
        ->where('defaults', ['valid_from' => '2026-12-19T10:00', 'valid_until' => '2026-12-19T23:59']));
});

it('rechaza períodos y datos que no valen', function (array $overrides, string $field) {
    ($this->as)($this->rosa)->post('/condominio/mis-visitas', ($this->data)($overrides))->assertSessionHasErrors($field);
    expect(($this->in)(fn () => VisitInvitation::query()->exists()))->toBeFalse();
})->with([
    'termina antes de empezar' => [['valid_until' => '2026-12-19T14:00'], 'valid_until'],
    'ya pasó' => [['valid_from' => '2026-12-18T08:00', 'valid_until' => '2026-12-18T09:00'], 'valid_until'],
    'más de 30 días' => [['valid_until' => '2027-01-19T15:00'], 'valid_until'],
    'con demasiada anticipación' => [['valid_from' => '2027-06-01T08:00', 'valid_until' => '2027-06-01T09:00'], 'valid_from'],
    'fecha que no es' => [['valid_from' => 'mañana no sé'], 'valid_from'],
    'fecha como arreglo' => [['valid_from' => ['2026-12-19']], 'valid_from'],
    'sin nombre' => [['name' => '   '], 'name'],
    'cero personas' => [['max_uses' => 0], 'max_uses'],
    'más de 100 personas' => [['max_uses' => 101], 'max_uses'],
    'CI en un grupo' => [['max_uses' => 5, 'document' => '123'], 'document'],
    'tipo desconocido' => [['type' => 'amigo'], 'type'],
]);

it('solo invita para una unidad donde vive hoy', function () {
    ($this->as)($this->rosa)->post('/condominio/mis-visitas', ($this->data)(['unit_id' => $this->other->id]))
        ->assertSessionHasErrors(['unit_id' => 'Elegí una de tus unidades.']);

    ($this->in)(fn () => UnitResident::query()->where('user_id', $this->rosa->id)->update(['until' => '2026-12-18']));
    ($this->as)($this->rosa)->post('/condominio/mis-visitas', ($this->data)())->assertForbidden();
});

it('quien no es residente no entra, aunque administre', function (CondominiumRole $role) {
    $user = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $user, $role);

    ($this->as)($user)->get('/condominio/mis-visitas')->assertForbidden();
    ($this->as)($user)->get('/condominio/mis-visitas/'.($this->invitation)()->id)->assertForbidden();
})->with([CondominiumRole::Admin, CondominiumRole::Board, CondominiumRole::Guard]);

it('cada residente ve y anula solo las suyas, aun en la misma unidad', function () {
    $mine = ($this->invitation)();
    $tenant = ($this->resident)('beto@demo.test', $this->unit, 'tenant');

    ($this->as)($tenant)->get('/condominio/mis-visitas')->assertInertia(fn (Assert $page) => $page->has('open', 0)->has('past', 0));
    ($this->as)($tenant)->get("/condominio/mis-visitas/{$mine->id}")->assertForbidden();
    ($this->as)($tenant)->delete("/condominio/mis-visitas/{$mine->id}")->assertForbidden();
    expect($mine->fresh()->revoked_at)->toBeNull();
});

it('anular una vigente la cierra; una terminada no cambia', function () {
    $open = ($this->invitation)();
    $used = ($this->invitation)(['uses' => 1]);

    ($this->as)($this->rosa)->delete("/condominio/mis-visitas/{$open->id}")->assertRedirect('/condominio/mis-visitas')
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Invitación anulada: ya no sirve en portería.']);
    ($this->as)($this->rosa)->delete("/condominio/mis-visitas/{$used->id}")
        ->assertInertiaFlash('toast', ['type' => 'info', 'message' => 'Esa invitación ya no estaba vigente.']);

    ($this->in)(function () use ($open, $used) {
        expect($open->fresh()->status())->toBe(InvitationStatus::Revoked)
            ->and($used->fresh()->revoked_at)->toBeNull();
    });
    ($this->as)($this->rosa)->get("/condominio/mis-visitas/{$open->id}")->assertInertia(fn (Assert $page) => $page->where('share', null));
});

it('las de otro condominio no existen', function () {
    $foreign = Condominium::factory()->create();
    $invitation = $this->tenant->run($foreign->id, function () {
        $unit = Unit::factory()->create(['code' => 'Z-1']);
        app(AddResident::class)->handle($unit, ['name' => 'Rosa', 'email' => 'rosa@demo.test', 'relation' => 'owner']);

        return VisitInvitation::query()->create([
            'public_id' => (string) Str::uuid(), 'code' => 'ABCD2345', 'unit_id' => $unit->id, 'host_id' => $this->rosa->id,
            'name' => 'Otra', 'valid_from' => now(), 'valid_until' => now()->addHour(),
        ]);
    });

    ($this->as)($this->rosa)->get('/condominio/mis-visitas')->assertInertia(fn (Assert $page) => $page->has('open', 0));
    ($this->as)($this->rosa)->get("/condominio/mis-visitas/{$invitation->id}")->assertNotFound();
    ($this->as)($this->rosa)->delete("/condominio/mis-visitas/{$invitation->id}")->assertNotFound();
    ($this->as)($this->rosa)->post('/condominio/mis-visitas', ($this->data)(['unit_id' => $invitation->unit_id]))->assertSessionHasErrors('unit_id');
});

it('el invitado abre el enlace sin cuenta y no ve datos personales de más', function () {
    $invitation = ($this->invitation)(['document' => '6543210', 'plate' => '1234ABC', 'instructions' => 'Tocar el timbre 2']);

    $response = $this->get('/visita/'.$invitation->token())->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/visit-invitation')
            ->where('status', 'active')
            ->where('invitation.host', 'rosa')
            ->where('invitation.unit', 'A-101')
            ->where('invitation.code', $invitation->formattedCode())
            ->where('invitation.instructions', 'Tocar el timbre 2')
            ->missing('invitation.document')
            ->missing('invitation.plate'));

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $response->assertDontSee('6543210')->assertDontSee('1234ABC');
    expect($this->tenant->has())->toBeFalse();
});

it('una invitación que ya no sirve no muestra ningún dato', function (array $overrides, string $status) {
    $invitation = ($this->invitation)($overrides);

    $this->get('/visita/'.$invitation->token())->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('status', $status)->where('invitation', null))
        ->assertDontSee('Torres del Sur');
})->with([
    'anulada' => [fn () => ['revoked_at' => now()], 'revoked'],
    'usada' => [['uses' => 1], 'used'],
    'vencida' => [fn () => ['valid_from' => now()->subDays(2), 'valid_until' => now()->subDay()], 'expired'],
]);

it('un token alterado o inventado da 404', function () {
    $invitation = ($this->invitation)();
    $token = $invitation->token();
    $altered = ($token[0] === 'A' ? 'B' : 'A').substr($token, 1);

    expect(InvitationToken::read($token))->toBe($invitation->public_id);

    foreach ([$altered, strrev($token), (string) $invitation->id, $invitation->public_id, $invitation->code, InvitationToken::make((string) Str::uuid())] as $bad) {
        $this->get('/visita/'.$bad)->assertNotFound();
    }
});

it('rotar la clave de la app no rompe los QR ya enviados', function () {
    $invitation = ($this->invitation)();
    $token = $invitation->token();
    $old = config('app.key');
    $rotate = function (array $previous) {
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.previous_keys' => $previous]);
        app()->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
    };

    $rotate([$old]);
    expect(InvitationToken::read($token))->toBe($invitation->public_id);

    $rotate([]);
    expect(InvitationToken::read($token))->toBeNull();
});

it('el alta queda en la auditoría sin lo que abre la puerta', function () {
    ($this->as)($this->rosa)->post('/condominio/mis-visitas', ($this->data)())->assertSessionHasNoErrors();

    $invitation = ($this->in)(fn () => VisitInvitation::query()->sole());
    $row = DB::table('activity_log')->where('subject_type', $invitation->getMorphClass())->where('subject_id', $invitation->id)->sole();

    expect(json_encode($row))->toContain('Luc')
        ->not->toContain($invitation->code)
        ->not->toContain($invitation->public_id);
});

it('una unidad con invitaciones no se borra', function () {
    ($this->in)(function () {
        $unit = Unit::factory()->create(['code' => 'C-303']);
        ($this->invitation)(['unit_id' => $unit->id]);

        expect(fn () => app(DeleteUnit::class)->handle($unit))->toThrow(ValidationException::class, 'invitaciones de visitas');
    });
});
