<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Task;
use Carbon\CarbonImmutable;

/**
 * R2 (TAR-01): cambia el estado de una tarea. Al finalizarla guarda cuándo; al reabrirla, lo borra.
 */
final class ChangeTaskStatus
{
    public function handle(Task $task, TaskStatus $status): Task
    {
        if ($task->status !== $status) {
            $task->fill(['status' => $status]);
            $task->forceFill(['completed_at' => $status === TaskStatus::Done ? CarbonImmutable::now() : null])->save();
        }

        return $task;
    }
}
