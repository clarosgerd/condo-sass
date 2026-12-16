<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Actions\RemoveResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UserInvitation;
use App\Shared\Audit\Activity;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * C9: auditoría de cambios y de roles.
 */

beforeEach(function () {
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create();
    $this->admin = User::factory()->create(['name' => 'Admin Uno']);
    app(AddMember::class)->handle($this->condominium, $this->admin, CondominiumRole::Admin);
});

/** @return list<Activity> */
function activitiesFor(string $class): array
{
    return Activity::query()->where('subject_type', (new $class)->getMorphClass())->orderBy('id')->get()->all();
}

it('registra alta, cambio y baja de una vivienda con condominio, autor y nombre', function () {
    $this->actingAs($this->admin)->post('/condominio/viviendas', [
        'code' => 'A-101', 'block' => 'A', 'type' => 'dwelling', 'is_active' => '1',
    ])->assertRedirect();
    $unit = $this->tenant->run($this->condominium->id, fn () => Unit::query()->where('code', 'A-101')->sole());

    $this->actingAs($this->admin)->put("/condominio/viviendas/{$unit->id}", [
        'code' => 'A-101', 'block' => 'B', 'type' => 'dwelling', 'is_active' => '1',
    ])->assertRedirect();
    $this->actingAs($this->admin)->delete("/condominio/viviendas/{$unit->id}")->assertRedirect();

    [$created, $updated, $deleted] = activitiesFor(Unit::class);

    expect($created->event)->toBe('created')
        ->and($created->condominium_id)->toBe($this->condominium->id)
        ->and($created->causer?->is($this->admin))->toBeTrue()
        ->and($created->getProperty('type'))->toBe('Unidad')
        ->and($created->getProperty('label'))->toBe('A-101')
        ->and($created->attribute_changes['attributes']['code'])->toBe('A-101')
        ->and($updated->event)->toBe('updated')
        ->and($updated->attribute_changes->toArray())->toEqual(['attributes' => ['block' => 'B'], 'old' => ['block' => 'A']])
        ->and($deleted->event)->toBe('deleted')
        ->and($deleted->getProperty('label'))->toBe('A-101');
});

it('no registra cambios vacíos', function () {
    $unit = $this->tenant->run($this->condominium->id, fn () => Unit::factory()->create(['code' => 'A-101']));
    $this->tenant->run($this->condominium->id, fn () => $unit->fresh()?->update(['code' => 'A-101']));

    expect(activitiesFor(Unit::class))->toHaveCount(1);
});

it('el hash del enlace de una invitación nunca va a la auditoría', function () {
    Notification::fake();

    $this->actingAs($this->admin)->post('/condominio/invitaciones', ['email' => 'guardia@ejemplo.bo', 'role' => 'guard'])->assertSessionHasNoErrors();
    $invitation = $this->tenant->run($this->condominium->id, fn () => UserInvitation::query()->sole());
    $this->actingAs($this->admin)->post("/condominio/invitaciones/{$invitation->id}/reenviar")->assertRedirect();

    $raw = DB::table('activity_log')->where('subject_type', $invitation->getMorphClass())->get()->toJson();

    expect(activitiesFor(UserInvitation::class))->not->toBeEmpty()
        ->and($raw)->not->toContain('token_hash')
        ->and($raw)->not->toContain($invitation->token_hash)
        ->and($raw)->toContain('guardia@ejemplo.bo');
});

it('registra los roles asignados y quitados, sin repetir uno que ya tenía', function () {
    $guard = User::factory()->create(['name' => 'Guardia', 'email' => 'guardia@ejemplo.bo']);
    app(AddMember::class)->handle($this->condominium, $guard, CondominiumRole::Guard);
    app(AddMember::class)->handle($this->condominium, $guard, CondominiumRole::Guard);

    $roles = Activity::query()->where('event', 'role_assigned')->where('properties->user', 'guardia@ejemplo.bo')->get();

    expect($roles)->toHaveCount(1)
        ->and($roles[0]->condominium_id)->toBe($this->condominium->id)
        ->and($roles[0]->subject_type)->toBe((new Membership)->getMorphClass())
        ->and($roles[0]->getProperty('label'))->toBe('Guardia · Guardia')
        ->and($roles[0]->getProperty('role'))->toBe('guard');

    // Un residente: el rol sale de su vivienda y se quita al sacarlo.
    $resident = $this->tenant->run($this->condominium->id, function () {
        $unit = Unit::factory()->create(['code' => 'A-101']);

        return app(AddResident::class)->handle($unit, ['name' => 'Ana', 'email' => 'ana@ejemplo.bo', 'relation' => 'owner']);
    });
    $this->tenant->run($this->condominium->id, fn () => app(RemoveResident::class)->handle($resident));

    $events = Activity::query()->where('properties->user', 'ana@ejemplo.bo')->orderBy('id')->pluck('event')->all();

    expect($events)->toBe(['role_assigned', 'role_removed']);
});

it('lo de la plataforma no tiene condominio; un condominio queda en su propia auditoría', function () {
    $superadmin = User::factory()->superadmin()->create();
    $this->actingAs($superadmin)->post('/plataforma/organizaciones', ['name' => 'Gestora Andina', 'country' => 'BO'])->assertRedirect();

    // La primera es la de la factory del beforeEach.
    $organization = collect(activitiesFor(Organization::class))->last();
    $condominium = activitiesFor(Condominium::class)[0];

    expect($organization->condominium_id)->toBeNull()
        ->and($organization->getProperty('label'))->toBe('Gestora Andina')
        ->and($condominium->condominium_id)->toBe($this->condominium->id);

    // Borrado, queda en la plataforma (su propia auditoría se va con él).
    $this->condominium->delete();
    $deleted = Activity::query()->where('event', 'deleted')->where('subject_type', $this->condominium->getMorphClass())->sole();

    expect($deleted->condominium_id)->toBeNull()
        ->and(Activity::query()->where('condominium_id', $this->condominium->id)->exists())->toBeFalse();
});

it('la página muestra solo la actividad del condominio activo, con los cambios', function () {
    $this->tenant->run($this->condominium->id, function () {
        $unit = Unit::factory()->create(['code' => 'A-101', 'block' => 'A']);
        $unit->update(['block' => 'B']);
    });
    $other = Condominium::factory()->create();
    $this->tenant->run($other->id, fn () => Unit::factory()->create(['code' => 'OTRA-1']));

    $this->actingAs($this->admin)->get('/condominio/auditoria')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/audit/index')
            ->where('activities.data.0.event', 'updated')
            ->where('activities.data.0.label', 'A-101')
            ->where('activities.data.0.changes', [['field' => 'block', 'old' => 'A', 'new' => 'B']])
            ->where('activities.data', fn ($data) => collect($data)->doesntContain('label', 'OTRA-1')));

    $this->actingAs($this->admin)->get('/condominio/auditoria?event=role_assigned')
        ->assertInertia(fn (Assert $page) => $page
            ->where('activities.total', 1)
            ->where('activities.data.0.label', 'Admin Uno · Administrador'));

    $this->actingAs($this->admin)->get('/condominio/auditoria?q=a-10')
        ->assertInertia(fn (Assert $page) => $page->where('activities.total', 2));
});

it('la ven administración y directorio; no el contador', function () {
    $board = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $board, CondominiumRole::Board);
    $accountant = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $accountant, CondominiumRole::Accountant);

    $this->actingAs($board)->get('/condominio/auditoria')->assertOk();
    $this->actingAs($accountant)->get('/condominio/auditoria')->assertForbidden();
});
