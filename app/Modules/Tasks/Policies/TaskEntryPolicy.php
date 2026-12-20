<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Policies;

use App\Models\User;
use App\Modules\Tasks\Models\TaskAttachment;
use App\Modules\Tasks\Models\TaskComment;
use App\Modules\Tenancy\Policies\TenantPolicy;
use Illuminate\Support\Facades\Gate;

/**
 * S1 y S2: un adjunto o un comentario lo borra la administración, o quien lo puso mientras todavía
 * pueda agregar otro. Los de una solicitud, solo quien la envió.
 */
final class TaskEntryPolicy extends TenantPolicy
{
    /** Un archivo lo ve quien ve su tarea o su solicitud. */
    public function view(User $user, TaskAttachment $attachment): bool
    {
        return Gate::forUser($user)->allows('view', $attachment->task ?? $attachment->request);
    }

    public function delete(User $user, TaskAttachment|TaskComment $entry): bool
    {
        $task = $entry->task;
        $gate = Gate::forUser($user);

        if ($entry instanceof TaskAttachment && $entry->request !== null) {
            return $gate->allows('attach', $entry->request);
        }

        return $task !== null && ($gate->allows('update', $task)
            || ($entry->user_id === $user->id && $gate->allows($entry instanceof TaskComment ? 'comment' : 'attach', $task)));
    }
}
