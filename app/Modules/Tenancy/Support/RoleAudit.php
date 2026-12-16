<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Models\User;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Models\Membership;

/**
 * C9: los roles viven en una tabla de spatie sin eventos, así que asignar y quitar se registra a
 * mano en la auditoría, sobre la membresía (que es del condominio).
 *
 * @internal
 */
final class RoleAudit
{
    public static function assigned(Membership $membership, User $user, CondominiumRole $role): void
    {
        self::log($membership, $user, $role, 'role_assigned');
    }

    public static function removed(Membership $membership, User $user, CondominiumRole $role): void
    {
        self::log($membership, $user, $role, 'role_removed');
    }

    private static function log(Membership $membership, User $user, CondominiumRole $role, string $event): void
    {
        activity('audit')
            ->performedOn($membership)
            ->event($event)
            ->withProperties([
                'type' => __('Rol'),
                'label' => $user->name.' · '.$role->label(),
                'role' => $role->value,
                'user' => $user->email,
            ])
            ->log($event);
    }
}
