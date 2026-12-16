<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Support\RoleAudit;
use App\Shared\Tenancy\TenantContext;

/**
 * Da acceso a un usuario a un condominio con un rol. Crea la membresía (o la reactiva) y asigna el
 * rol solo en ese condominio. Si ya tenía el rol, no cambia nada.
 */
final class AddMember
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(Condominium $condominium, User $user, CondominiumRole $role): Membership
    {
        $membership = Membership::query()->firstOrNew([
            'user_id' => $user->id,
            'condominium_id' => $condominium->id,
        ]);
        $membership->status = Membership::STATUS_ACTIVE;
        $membership->save();

        $this->tenant->run($condominium->id, function () use ($membership, $user, $role): void {
            $user->unsetRelation('roles')->unsetRelation('permissions');

            if (! $user->hasRole($role->value)) {
                $user->assignRole($role->value);
                RoleAudit::assigned($membership, $user, $role);
            }

            $user->unsetRelation('roles')->unsetRelation('permissions');
        });

        return $membership;
    }
}
