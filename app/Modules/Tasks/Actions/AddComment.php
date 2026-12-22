<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskComment;
use App\Modules\Tasks\Support\TaskNotices;

/**
 * S2 (TAR-05): comenta una tarea.
 */
final class AddComment
{
    public function __construct(private readonly TaskNotices $notices) {}

    public function handle(Task $task, string $body, ?int $userId): TaskComment
    {
        $comment = new TaskComment(['body' => trim($body)]);
        $comment->forceFill(['task_id' => $task->id, 'user_id' => $userId])->save();
        $this->notices->commented($task, $comment);

        return $comment;
    }
}
