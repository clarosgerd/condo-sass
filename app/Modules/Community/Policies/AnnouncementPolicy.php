<?php

declare(strict_types=1);

namespace App\Modules\Community\Policies;

use App\Models\User;
use App\Modules\Community\Models\Announcement;
use App\Modules\Community\Support\Audience;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;
use App\Shared\Tenancy\TenantContext;

/**
 * I2: la administración (community.manage) escribe, publica y ve todos con sus lecturas. Los demás
 * leen los publicados de su audiencia (01-producto §3: comunicados L para todos menos
 * mantenimiento). Solo lo ve la audiencia elegida.
 */
final class AnnouncementPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->manage($user) || (app(TenantContext::class)->has() && Audience::canRead($user->id));
    }

    public function view(User $user, Announcement $announcement): bool
    {
        return $this->allows($user, Permission::CommunityManage, $announcement)
            || (app(TenantContext::class)->has() && Audience::reaches($announcement, $user->id));
    }

    public function manage(User $user): bool
    {
        return $this->allows($user, Permission::CommunityManage);
    }

    public function update(User $user, Announcement $announcement): bool
    {
        return $this->allows($user, Permission::CommunityManage, $announcement);
    }

    public function publish(User $user, Announcement $announcement): bool
    {
        return ! $announcement->isPublished() && $this->allows($user, Permission::CommunityManage, $announcement);
    }

    public function delete(User $user, Announcement $announcement): bool
    {
        return $this->allows($user, Permission::CommunityManage, $announcement);
    }
}
