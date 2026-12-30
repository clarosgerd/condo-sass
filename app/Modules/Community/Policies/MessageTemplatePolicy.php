<?php

declare(strict_types=1);

namespace App\Modules\Community\Policies;

use App\Models\User;
use App\Modules\Community\Models\MessageTemplate;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * Los mensajes para WhatsApp los usa y los edita la administración (community.manage).
 */
final class MessageTemplatePolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::CommunityManage);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, MessageTemplate $template): bool
    {
        return $this->allows($user, Permission::CommunityManage, $template);
    }

    /** Los que usa el sistema (con key) se editan, pero no se borran. */
    public function delete(User $user, MessageTemplate $template): bool
    {
        return $template->key === null && $this->update($user, $template);
    }
}
