<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Policies;

use App\Models\User;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Models\UserInvitation;

/**
 * C7: la administración invita, reenvía y revoca ("Usuarios y roles" de la matriz). Aceptar puede
 * solo la persona invitada, mientras la invitación esté vigente.
 */
final class UserInvitationPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::MembersManage);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::MembersManage);
    }

    public function update(User $user, UserInvitation $invitation): bool
    {
        return ! $invitation->isAccepted() && $this->allows($user, Permission::MembersManage, $invitation);
    }

    public function delete(User $user, UserInvitation $invitation): bool
    {
        return ! $invitation->isAccepted() && $this->allows($user, Permission::MembersManage, $invitation);
    }

    public function accept(User $user, UserInvitation $invitation): bool
    {
        return $invitation->isPending() && $invitation->isFor($user);
    }
}
