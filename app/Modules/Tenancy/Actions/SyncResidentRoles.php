<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Models\UnitResident;
use App\Modules\Tenancy\Support\RoleAudit;
use App\Shared\Tenancy\TenantContext;

/**
 * C4: el acceso de un residente al condominio sale de sus viviendas. Propietario de alguna →
 * rol Propietario; inquilino o familiar → rol Inquilino. Sin viviendas pierde esos roles y, si no
 * le queda ningún otro rol, la membresía queda inactiva. Los roles del personal no se tocan.
 *
 * Se llama en el condominio activo, después de agregar, editar o quitar un residente.
 */
final class SyncResidentRoles
{
    private const array RESIDENT_ROLES = [CondominiumRole::Owner, CondominiumRole::Tenant];

    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(User $user): void
    {
        $condominiumId = $this->tenant->idOrFail();

        $wanted = UnitResident::query()->where('user_id', $user->id)->get()
            ->map(fn (UnitResident $resident): CondominiumRole => $resident->relation->role())
            ->unique()
            ->values();

        $user->unsetRelation('roles')->unsetRelation('permissions');
        $assigned = [];
        $removed = [];

        foreach (self::RESIDENT_ROLES as $role) {
            $should = $wanted->contains($role);

            if ($should && ! $user->hasRole($role->value)) {
                $user->assignRole($role->value);
                $assigned[] = $role;
            } elseif (! $should && $user->hasRole($role->value)) {
                $user->removeRole($role->value);
                $removed[] = $role;
            }
        }

        $user->unsetRelation('roles')->unsetRelation('permissions');

        $membership = Membership::query()->firstOrNew(['user_id' => $user->id, 'condominium_id' => $condominiumId]);
        $hasAnyRole = $user->roles()->exists();

        if ($hasAnyRole) {
            $membership->status = Membership::STATUS_ACTIVE;
            $membership->save();
        } elseif ($membership->exists) {
            $membership->status = Membership::STATUS_INACTIVE;
            $membership->save();
        }

        if (! $membership->exists) {
            return;
        }

        foreach ($assigned as $role) {
            RoleAudit::assigned($membership, $user, $role);
        }

        foreach ($removed as $role) {
            RoleAudit::removed($membership, $user, $role);
        }
    }
}
