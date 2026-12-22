<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Models\AuthorizedVisitor;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * P1 (ACC-11): personal doméstico y visitas frecuentes, con sus días y su horario.
 */

beforeEach(function () {
    $this->mine = '/condominio/mis-visitas-frecuentes';
    $this->all = '/condominio/porteria/frecuentes';

    $this->travelTo(CarbonImmutable::parse('2026-12-19 14:00:00', 'UTC'));
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback) => app(TenantContext::class)->run($this->condominium->id, $callback);
    $this->unit = ($this->in)(fn () => Unit::factory()->create(['code' => 'A-101']));
    $this->other = ($this->in)(fn () => Unit::factory()->create(['code' => 'B-202']));

    $this->resident = function (string $email, Unit $unit, string $relation = 'owner') {
        $user = User::factory()->create(['email' => $email, 'name' => Str::before($email, '@')]);
        ($this->in)(fn () => app(AddResident::class)->handle($unit, ['name' => $user->name, 'email' => $email, 'relation' => $relation]));

        return $user;
    };
    $this->member = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $user;
    };
    $this->as = fn (User $user) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);

    $this->rosa = ($this->resident)('rosa@demo.test', $this->unit);
    $this->data = fn (array $overrides = []) => [
        'unit_id' => $this->unit->id, 'type' => 'domestic', 'name' => 'Juana Choque', 'document' => '3344556',
        'days' => [1, 3, 5], 'starts_at' => '08:00', 'ends_at' => '17:00', ...$overrides,
    ];
    $this->visitor = fn (User $host, array $overrides = []) => ($this->in)(fn () => AuthorizedVisitor::query()->create([
        ...($this->data)(), 'host_id' => $host->id, ...$overrides,
    ]));
});

it('el residente carga a alguien con sus días y su horario', function () {
    ($this->as)($this->rosa)->post($this->mine, ($this->data)([
        'name' => '  Juana   Choque ', 'document' => ' 33 445-5k ', 'plate' => '1234 abc', 'days' => ['5', '1', '3'],
    ]))->assertSessionHasNoErrors()->assertRedirect($this->mine);

    $visitor = ($this->in)(fn () => AuthorizedVisitor::query()->sole());
    expect($visitor->only(['name', 'document', 'plate', 'days', 'host_id', 'by_administration', 'is_active']))->toBe([
        'name' => 'Juana Choque', 'document' => '33445-5K', 'plate' => '1234ABC', 'days' => [1, 3, 5],
        'host_id' => $this->rosa->id, 'by_administration' => false, 'is_active' => true,
    ]);

    ($this->as)($this->rosa)->get($this->mine)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('condominium/access/frequent/mine')
        ->has('visitors', 1)
        ->where('visitors.0.unit', 'A-101')
        ->where('visitors.0.schedule', 'Lun, Mié, Vie · 08:00 a 17:00')
        ->where('units', [['value' => $this->unit->id, 'label' => 'A-101']]));
});

it('describe el horario', function (array $overrides, string $label) {
    expect(($this->visitor)($this->rosa, $overrides)->fresh()->scheduleLabel())->toBe($label);
})->with([
    'todo el día' => [['days' => [1, 2, 3, 4, 5, 6, 7], 'starts_at' => null, 'ends_at' => null], 'Todos los días · todo el día'],
    'entre semana' => [['days' => [1, 2, 3, 4, 5]], 'Lunes a viernes · 08:00 a 17:00'],
    'de noche' => [['days' => [6], 'starts_at' => '22:00', 'ends_at' => '06:00'], 'Sáb · 22:00 a 06:00 del día siguiente'],
]);

it('rechaza datos que no valen', function (array $overrides, string $field) {
    ($this->as)($this->rosa)->post($this->mine, ($this->data)($overrides))->assertSessionHasErrors($field);
    expect(($this->in)(fn () => AuthorizedVisitor::query()->exists()))->toBeFalse();
})->with([
    'sin CI' => [['document' => ' '], 'document'],
    'CI con símbolos' => [['document' => '12/3'], 'document'],
    'CI como arreglo' => [['document' => ['1']], 'document'],
    'sin nombre' => [['name' => ''], 'name'],
    'sin días' => [['days' => []], 'days'],
    'día que no existe' => [['days' => [8]], 'days.0'],
    'día repetido' => [['days' => [1, 1]], 'days.0'],
    'solo una hora' => [['ends_at' => ''], 'ends_at'],
    'misma hora' => [['ends_at' => '08:00'], 'ends_at'],
    'hora inventada' => [['starts_at' => '25:00'], 'starts_at'],
    'tipo desconocido' => [['type' => 'amigo'], 'type'],
]);

it('el residente la edita y la pausa, sin cambiar la unidad', function () {
    $visitor = ($this->visitor)($this->rosa);

    ($this->as)($this->rosa)->put("{$this->mine}/{$visitor->id}", ($this->data)(['unit_id' => $this->other->id, 'days' => [2], 'is_active' => false]))
        ->assertSessionHasNoErrors();

    expect($visitor->fresh()->only(['unit_id', 'days', 'is_active']))->toBe(['unit_id' => $this->unit->id, 'days' => [2], 'is_active' => false]);
});

it('cada residente lleva las suyas, aun en la misma unidad', function () {
    $visitor = ($this->visitor)($this->rosa);
    $tenant = ($this->resident)('beto@demo.test', $this->unit, 'tenant');

    ($this->as)($tenant)->get($this->mine)->assertInertia(fn (Assert $page) => $page->has('visitors', 0));
    ($this->as)($tenant)->put("{$this->mine}/{$visitor->id}", ($this->data)())->assertForbidden();

    // Puede cargar el mismo CI: no se entera de que ya está. Dos veces la misma persona, no.
    ($this->as)($tenant)->post($this->mine, ($this->data)())->assertSessionHasNoErrors();
    ($this->as)($tenant)->post($this->mine, ($this->data)())->assertSessionHasErrors('document');
    ($this->as)($tenant)->post($this->mine, ($this->data)(['unit_id' => $this->other->id]))->assertSessionHasErrors('unit_id');
});

it('quien se mudó ya no las maneja', function () {
    $visitor = ($this->visitor)($this->rosa);
    ($this->in)(fn () => app(AddResident::class)->handle($this->other, ['name' => 'rosa', 'email' => 'rosa@demo.test', 'relation' => 'owner']));
    ($this->in)(fn () => UnitResident::query()->where('user_id', $this->rosa->id)->where('unit_id', $this->unit->id)->update(['until' => '2026-12-18']));

    ($this->as)($this->rosa)->get($this->mine)->assertOk()->assertInertia(fn (Assert $page) => $page->has('visitors', 0));
    ($this->as)($this->rosa)->put("{$this->mine}/{$visitor->id}", ($this->data)())->assertForbidden();
});

it('la administración ve todas, carga para cualquier unidad y pausa las de un residente', function () {
    $visitor = ($this->visitor)($this->rosa);
    $admin = ($this->member)(CondominiumRole::Admin);

    ($this->as)($admin)->post($this->all, ($this->data)(['unit_id' => $this->other->id, 'name' => 'Carlos', 'document' => '999', 'type' => 'frequent']))
        ->assertSessionHasNoErrors()->assertRedirect($this->all);
    ($this->as)($admin)->get($this->all)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('condominium/access/frequent/index')
        ->where('visitors.data', fn ($rows) => collect($rows)->map(fn ($row) => [$row['name'], $row['unit'], $row['host']])->all() === [
            ['Carlos', 'B-202', 'Administración'], ['Juana Choque', 'A-101', 'rosa'],
        ]));

    ($this->as)($admin)->put("{$this->all}/{$visitor->id}", ($this->data)(['is_active' => false]))->assertSessionHasNoErrors();
    expect($visitor->fresh()->only(['is_active', 'host_id', 'by_administration']))->toBe(['is_active' => false, 'host_id' => $this->rosa->id, 'by_administration' => false]);

    foreach (['status=paused' => 'Juana Choque', 'q=999' => 'Carlos', 'unit='.$this->other->id => 'Carlos'] as $query => $name) {
        ($this->as)($admin)->get($this->all.'?'.$query)->assertInertia(fn (Assert $page) => $page->has('visitors.data', 1)->where('visitors.data.0.name', $name));
    }
});

it('la lista completa es solo para quien tiene access.manage', function (CondominiumRole $role) {
    $visitor = ($this->visitor)($this->rosa);
    $user = ($this->member)($role);

    ($this->as)($user)->get($this->all)->assertForbidden();
    ($this->as)($user)->post($this->all, ($this->data)())->assertForbidden();
    ($this->as)($user)->put("{$this->all}/{$visitor->id}", ($this->data)())->assertForbidden();
    ($this->as)($user)->get($this->mine)->assertForbidden();
})->with([CondominiumRole::Board, CondominiumRole::Accountant, CondominiumRole::Guard, CondominiumRole::Owner]);

it('las de otro condominio no existen', function () {
    $foreign = app(TenantContext::class)->run(Condominium::factory()->create()->id, fn () => AuthorizedVisitor::query()->create([
        ...($this->data)(), 'unit_id' => Unit::factory()->create()->id, 'host_id' => $this->rosa->id,
    ]));
    $admin = ($this->member)(CondominiumRole::Admin);

    ($this->as)($admin)->get($this->all)->assertInertia(fn (Assert $page) => $page->has('visitors.data', 0));
    ($this->as)($admin)->put("{$this->all}/{$foreign->id}", ($this->data)())->assertNotFound();
    ($this->as)($admin)->post($this->all, ($this->data)(['unit_id' => $foreign->unit_id]))->assertSessionHasErrors('unit_id');
    ($this->as)($this->rosa)->put("{$this->mine}/{$foreign->id}", ($this->data)())->assertNotFound();
});

it('los cambios quedan en la auditoría y la unidad no se borra', function () {
    $visitor = ($this->visitor)($this->rosa, ['unit_id' => $this->other->id]);
    ($this->in)(fn () => $visitor->update(['is_active' => false]));

    expect(DB::table('activity_log')->where('subject_type', $visitor->getMorphClass())->where('subject_id', $visitor->id)->orderBy('id')->pluck('event')->all())
        ->toBe(['created', 'updated']);
    ($this->in)(fn () => expect(fn () => app(DeleteUnit::class)->handle($this->other))->toThrow(ValidationException::class, 'visitas frecuentes'));
});
