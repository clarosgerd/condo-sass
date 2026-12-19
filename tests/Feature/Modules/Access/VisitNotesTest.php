<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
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
use Inertia\Testing\AssertableInertia as Assert;

/*
 * M2 (ACC-07): editar las observaciones de una visita, con el cambio en la auditoría.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-18 17:00', 'America/La_Paz'));
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create();
    app(EnsureDefaultAccessPoint::class)->handle($this->condominium->id);

    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };

    // Horas de pared de La Paz; Eloquent guarda los dígitos, así que van en UTC.
    $at = fn (string $time) => CarbonImmutable::parse($time, 'America/La_Paz')->utc();
    $this->visit = fn (?string $out = null, ?Condominium $condominium = null) => $this->tenant->run(($condominium ?? $this->condominium)->id, fn () => Visit::query()->create([
        'client_uuid' => (string) Str::uuid7(), 'document' => '5123456', 'notes' => 'Antes',
        'entered_at' => $at('2026-12-16 09:00'), 'exited_at' => $out === null ? null : $at($out),
        'access_point_id' => AccessPoint::query()->sole()->id,
    ]));
    $this->url = fn (Visit $visit) => "/condominio/porteria/visitas/{$visit->id}/observaciones";
});

it('guarda las observaciones, deja el antes y el después en la auditoría y vuelve a la pantalla', function () {
    $visit = ($this->visit)('2026-12-17 10:00');
    $from = '/condominio/porteria/bitacora?status=exited';

    ($this->as)(CondominiumRole::Admin)->from($from)->put(($this->url)($visit), ['notes' => '  Después  '])
        ->assertSessionHasNoErrors()->assertRedirect($from)
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Observaciones guardadas.']);

    $activity = DB::table('activity_log')->where('subject_type', $visit->getMorphClass())->where('subject_id', $visit->id)->where('event', 'updated')->sole();
    expect($visit->fresh()?->notes)->toBe('Después')
        ->and($activity->causer_id)->toBe(auth()->id())
        ->and(json_decode((string) $activity->attribute_changes, true))->toEqual(['attributes' => ['notes' => 'Después'], 'old' => ['notes' => 'Antes']]);
});

it('guardar lo mismo no ensucia la auditoría, y vacías quedan en null', function () {
    $visit = ($this->visit)();
    $guard = ($this->as)(CondominiumRole::Guard);
    $updates = fn () => DB::table('activity_log')->where('subject_type', $visit->getMorphClass())->where('subject_id', $visit->id)->where('event', 'updated')->count();

    $guard->put(($this->url)($visit), ['notes' => 'Antes'])->assertSessionHasNoErrors();
    expect($updates())->toBe(0);

    $guard->put(($this->url)($visit), ['notes' => '  '])->assertSessionHasNoErrors();
    expect($visit->fresh()?->notes)->toBeNull()->and($updates())->toBe(1);
});

it('valida el largo y que venga el campo', function () {
    $visit = ($this->visit)();
    $admin = ($this->as)(CondominiumRole::Admin);

    $admin->put(($this->url)($visit), ['notes' => str_repeat('a', 501)])->assertSessionHasErrors('notes');
    $admin->put(($this->url)($visit), [])->assertSessionHasErrors('notes');
    expect($visit->fresh()?->notes)->toBe('Antes');
});

it('cada rol edita lo que le toca', function (CondominiumRole $role, ?string $out, bool $allowed) {
    $visit = ($this->visit)($out);

    ($this->as)($role)->put(($this->url)($visit), ['notes' => 'Después'])->assertStatus($allowed ? 302 : 403);
    expect($visit->fresh()?->notes)->toBe($allowed ? 'Después' : 'Antes');
})->with([
    'guardia, adentro' => [CondominiumRole::Guard, null, true],
    'guardia, salió hoy a las 00:00' => [CondominiumRole::Guard, '2026-12-18 00:00', true],
    'guardia, salió ayer a las 23:59' => [CondominiumRole::Guard, '2026-12-17 23:59', false],
    'administración, salió ayer' => [CondominiumRole::Admin, '2026-12-17 23:59', true],
    'directorio' => [CondominiumRole::Board, null, false],
    'contador' => [CondominiumRole::Accountant, null, false],
    'propietario' => [CondominiumRole::Owner, null, false],
]);

it('la bitácora ofrece editar a la administración y no al directorio', function () {
    ($this->visit)('2026-12-17 10:00');

    foreach ([[CondominiumRole::Admin, true], [CondominiumRole::Board, false]] as [$role, $can]) {
        ($this->as)($role)->get('/condominio/porteria/bitacora')
            ->assertInertia(fn (Assert $page) => $page->where('visits.data.0.can_edit_notes', $can));
    }
});

it('no encuentra una visita de otro condominio', function () {
    $other = Condominium::factory()->create();
    app(EnsureDefaultAccessPoint::class)->handle($other->id);
    $foreign = ($this->visit)(null, $other);

    ($this->as)(CondominiumRole::Admin)->put(($this->url)($foreign), ['notes' => 'Después'])->assertNotFound();
});
