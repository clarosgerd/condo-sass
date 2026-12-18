<?php

declare(strict_types=1);

namespace App\Modules\Community\Policies;

use App\Models\User;
use App\Modules\Community\Models\Document;
use App\Modules\Community\Support\Audience;
use App\Modules\Community\Support\DocumentVisibility;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;
use App\Shared\Tenancy\TenantContext;

/**
 * I3: la administración (community.manage) sube, edita, borra y ve todos los documentos. Los demás
 * ven y bajan los que tienen alguno de sus roles (01-producto §3: documentos L para todos menos
 * mantenimiento).
 */
final class DocumentPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->manage($user) || (app(TenantContext::class)->has() && Audience::canRead($user->id));
    }

    public function view(User $user, Document $document): bool
    {
        return $this->allows($user, Permission::CommunityManage, $document)
            || (app(TenantContext::class)->has() && DocumentVisibility::sees($document, $user->id));
    }

    public function manage(User $user): bool
    {
        return $this->allows($user, Permission::CommunityManage);
    }

    public function update(User $user, Document $document): bool
    {
        return $this->allows($user, Permission::CommunityManage, $document);
    }

    public function delete(User $user, Document $document): bool
    {
        return $this->allows($user, Permission::CommunityManage, $document);
    }
}
