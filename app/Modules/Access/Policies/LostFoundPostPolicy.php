<?php

declare(strict_types=1);

namespace App\Modules\Access\Policies;

use App\Models\User;
use App\Modules\Access\Enums\LostFoundStatus;
use App\Modules\Access\Models\LostFoundPost;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * LF1 (ACC-19): el tablón lo ven y publican residentes, portería y la administración
 * (lost_found.post). Portería y la administración (lost_found.manage) ven quién publicó y resuelven
 * o sacan cualquiera; cada uno, los suyos.
 */
final class LostFoundPostPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::LostFoundPost) || $this->allows($user, Permission::LostFoundManage);
    }

    public function view(User $user, LostFoundPost $post): bool
    {
        return $post->status !== LostFoundStatus::Removed && $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::LostFoundPost);
    }

    /** Ver quién lo publicó. */
    public function manage(User $user, ?LostFoundPost $post = null): bool
    {
        return $this->allows($user, Permission::LostFoundManage, $post);
    }

    public function resolve(User $user, LostFoundPost $post): bool
    {
        return $post->status === LostFoundStatus::Open && ($this->manage($user, $post) || $this->own($user, $post));
    }

    public function remove(User $user, LostFoundPost $post): bool
    {
        return $post->status !== LostFoundStatus::Removed && ($this->manage($user, $post) || $this->own($user, $post));
    }

    private function own(User $user, LostFoundPost $post): bool
    {
        return $post->user_id === $user->id && $this->allows($user, Permission::LostFoundPost, $post);
    }
}
