<?php

declare(strict_types=1);

namespace App\Modules\Access\Policies;

use App\Models\User;
use App\Modules\Access\Models\AuthorizedVisitor;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;
use App\Shared\Tenancy\TenantContext;

/**
 * P1 (ACC-11): el residente vigente lleva las que cargó él; no ve las de otros de su unidad. La
 * administración (access.manage) ve y cambia todas las del condominio.
 */
final class AuthorizedVisitorPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return app(TenantContext::class)->has() && app(ListResidentUnits::class)->handle($user->id) !== [];
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, AuthorizedVisitor $visitor): bool
    {
        return $visitor->condominium_id === app(TenantContext::class)->id()
            && ! $visitor->by_administration
            && $visitor->host_id === $user->id
            && app(ListResidentUnits::class)->includes($user->id, $visitor->unit_id);
    }

    public function manageAny(User $user): bool
    {
        return $this->allows($user, Permission::AccessManage);
    }

    public function manage(User $user, AuthorizedVisitor $visitor): bool
    {
        return $this->allows($user, Permission::AccessManage, $visitor);
    }
}
