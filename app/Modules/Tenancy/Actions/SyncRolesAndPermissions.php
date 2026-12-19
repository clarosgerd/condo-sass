<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Authorization\Permission;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Lleva el catálogo (Permission, CondominiumRole) a las tablas de spatie: crea lo que falta, ajusta
 * los permisos de cada rol y borra permisos y roles globales que ya no están en el catálogo.
 * Idempotente. Se llama desde una migración cada vez que el catálogo cambia.
 *
 * Los roles del catálogo son globales (condominium_id nulo); se asignan por condominio.
 */
final class SyncRolesAndPermissions
{
    private const string GUARD = 'web';

    public function __construct(private readonly PermissionRegistrar $registrar) {}

    public function handle(): void
    {
        DB::transaction(function (): void {
            $permissionNames = array_map(fn (Permission $p) => $p->value, Permission::cases());
            $roleNames = array_map(fn (CondominiumRole $r) => $r->value, CondominiumRole::cases());

            foreach ($permissionNames as $name) {
                PermissionModel::query()->firstOrCreate(['name' => $name, 'guard_name' => self::GUARD]);
            }

            PermissionModel::query()->where('guard_name', self::GUARD)->whereNotIn('name', $permissionNames)->delete();
            Role::query()->whereNull('condominium_id')->where('guard_name', self::GUARD)->whereNotIn('name', $roleNames)->delete();

            foreach (CondominiumRole::cases() as $role) {
                $model = Role::query()->firstOrCreate(
                    ['name' => $role->value, 'guard_name' => self::GUARD, 'condominium_id' => null],
                );

                $model->syncPermissions(array_map(fn (Permission $p) => $p->value, $role->permissions()));
            }
        });

        $this->registrar->forgetCachedPermissions();
    }
}
