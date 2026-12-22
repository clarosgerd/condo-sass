<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Policies;

use App\Models\User;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * R1: la administración (tasks.manage) crea, edita y finaliza. El directorio (tasks.view) ve todas.
 * Mantenimiento (tasks.work) ve las que tiene asignadas y avisa en qué están, hasta que se finalizan.
 *
 * S3: una archivada no se cambia: primero se restaura. Solo una archivada se borra.
 */
final class TaskPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->viewAll($user) || $this->allows($user, Permission::TasksWork);
    }

    /** Todas, no solo las asignadas. */
    public function viewAll(User $user): bool
    {
        return $this->allows($user, Permission::TasksView);
    }

    public function view(User $user, Task $task): bool
    {
        return $this->allows($user, Permission::TasksView, $task) || $this->isAssigned($user, $task);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::TasksManage);
    }

    public function update(User $user, Task $task): bool
    {
        return ! $task->isArchived() && $this->allows($user, Permission::TasksManage, $task);
    }

    /** Restaurarla o borrarla. */
    public function manageArchived(User $user, Task $task): bool
    {
        return $task->isArchived() && $this->allows($user, Permission::TasksManage, $task);
    }

    public function changeStatus(User $user, Task $task): bool
    {
        return $this->update($user, $task) || (! $task->isArchived() && $task->status !== TaskStatus::Done && $this->isAssigned($user, $task));
    }

    /** S1: adjuntar, quien puede cambiarla. */
    public function attach(User $user, Task $task): bool
    {
        return $this->changeStatus($user, $task);
    }

    /** S2: comentar, quien la ve. */
    public function comment(User $user, Task $task): bool
    {
        return ! $task->isArchived() && $this->view($user, $task);
    }

    private function isAssigned(User $user, Task $task): bool
    {
        return $task->assignee_id === $user->id && $this->allows($user, Permission::TasksWork, $task);
    }
}
