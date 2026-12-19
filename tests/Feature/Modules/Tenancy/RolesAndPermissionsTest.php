<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\SyncRolesAndPermissions;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Authorization\TenantAuthorization;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->tenant = app(TenantContext::class);
    $this->tenant->forget();
});

it('la migración deja el catálogo de roles y permisos en la base', function () {
    $roles = Role::query()->with('permissions')->get();

    expect($roles->pluck('name')->sort()->values()->all())
        ->toBe(collect(CondominiumRole::cases())->pluck('value')->sort()->values()->all())
        ->and($roles->every(fn (Role $role) => $role->getAttribute('condominium_id') === null))->toBeTrue()
        ->and(PermissionModel::query()->pluck('name')->sort()->values()->all())
        ->toBe(collect(Permission::cases())->pluck('value')->sort()->values()->all());

    foreach (CondominiumRole::cases() as $role) {
        expect($roles->firstWhere('name', $role->value)->permissions->pluck('name')->sort()->values()->all())
            ->toBe(collect($role->permissions())->pluck('value')->sort()->values()->all());
    }
});

it('sincronizar es idempotente y borra lo que salió del catálogo', function () {
    PermissionModel::query()->create(['name' => 'viejo.permiso', 'guard_name' => 'web']);
    Role::query()->create(['name' => 'rol-viejo', 'guard_name' => 'web', 'condominium_id' => null]);

    app(SyncRolesAndPermissions::class)->handle();
    app(SyncRolesAndPermissions::class)->handle();

    expect(PermissionModel::query()->where('name', 'viejo.permiso')->exists())->toBeFalse()
        ->and(Role::query()->where('name', 'rol-viejo')->exists())->toBeFalse()
        ->and(Role::query()->count())->toBe(count(CondominiumRole::cases()));
});

it('todos los permisos llevan punto, para no chocar con las habilidades de las Policies', function () {
    foreach (Permission::cases() as $permission) {
        expect($permission->value)->toContain('.');
    }
});

it('un usuario con roles distintos en dos condominios actúa según cada uno', function () {
    [$a, $b] = Condominium::factory()->count(2)->create();
    $user = User::factory()->create();
    app(AddMember::class)->handle($a, $user, CondominiumRole::Admin);
    app(AddMember::class)->handle($b, $user, CondominiumRole::Owner);

    $auth = app(TenantAuthorization::class);

    // El mismo objeto User en los dos condominios: los roles cargados no se arrastran.
    $inA = $this->tenant->run($a->id, fn () => $auth->allows($user, Permission::CondominiumUpdate));
    $inB = $this->tenant->run($b->id, fn () => $auth->allows($user, Permission::CondominiumUpdate));
    $againA = $this->tenant->run($a->id, fn () => $auth->allows($user, Permission::CondominiumUpdate));

    expect($inA)->toBeTrue()->and($inB)->toBeFalse()->and($againA)->toBeTrue()
        ->and($auth->allows($user, Permission::CondominiumUpdate))->toBeFalse();
});

it('por la web, el rol que vale es el del condominio activo', function () {
    [$a, $b] = Condominium::factory()->count(2)->create();
    $user = User::factory()->create();
    app(AddMember::class)->handle($a, $user, CondominiumRole::Admin);
    app(AddMember::class)->handle($b, $user, CondominiumRole::Owner);

    $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $a->id])
        ->get('/condominio/ajustes')->assertOk();

    $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $b->id])
        ->get('/condominio/ajustes')->assertForbidden();
});

it('el rol se guarda solo en ese condominio y se borra con él', function () {
    $condominium = Condominium::factory()->create();
    $user = User::factory()->create();
    app(AddMember::class)->handle($condominium, $user, CondominiumRole::Board);

    expect(DB::table('model_has_roles')->where('model_id', $user->id)->pluck('condominium_id')->all())
        ->toBe([$condominium->id]);

    $condominium->delete();

    expect(DB::table('model_has_roles')->where('model_id', $user->id)->count())->toBe(0);
});

it('agregar un miembro reactiva su membresía y no duplica el rol', function () {
    $condominium = Condominium::factory()->create();
    $user = User::factory()->create();
    $add = app(AddMember::class);

    $add->handle($condominium, $user, CondominiumRole::Guard);
    Membership::query()->where('user_id', $user->id)->update(['status' => Membership::STATUS_INACTIVE]);
    $add->handle($condominium, $user, CondominiumRole::Guard);

    expect(Membership::query()->where('user_id', $user->id)->sole()->status)->toBe(Membership::STATUS_ACTIVE)
        ->and(DB::table('model_has_roles')->where('model_id', $user->id)->count())->toBe(1);
});

it('sin condominio activo no hay permisos', function () {
    $condominium = Condominium::factory()->create();
    $user = User::factory()->create();
    app(AddMember::class)->handle($condominium, $user, CondominiumRole::Admin);

    expect(app(TenantAuthorization::class)->allows($user, Permission::CondominiumUpdate))->toBeFalse()
        ->and(app(TenantAuthorization::class)->permissionsOf($user))->toBe([])
        ->and($user->fresh()?->can(Permission::CondominiumUpdate->value))->toBeFalse();
});

it('niega un modelo de otro condominio aunque el rol tenga el permiso', function () {
    [$a, $b] = Condominium::factory()->count(2)->create();
    $user = User::factory()->create();
    app(AddMember::class)->handle($a, $user, CondominiumRole::Admin);
    $unitOfB = $this->tenant->run($b->id, fn () => Unit::factory()->create());

    $allowed = $this->tenant->run($a->id, fn () => app(TenantAuthorization::class)->allows($user, Permission::UnitsManage, $unitOfB));

    expect($allowed)->toBeFalse();
});

it('no deja fijar el condominio de los permisos por fuera de TenantContext', function () {
    $condominium = Condominium::factory()->create();

    $this->tenant->run($condominium->id, fn () => setPermissionsTeamId($condominium->id + 1));
})->throws(LogicException::class);

it('fijar el mismo condominio activo, o ninguno sin contexto, no hace nada', function () {
    $condominium = Condominium::factory()->create();

    $this->tenant->run($condominium->id, fn () => setPermissionsTeamId($condominium->id));
    setPermissionsTeamId(null);

    expect(getPermissionsTeamId())->toBeNull();
});
