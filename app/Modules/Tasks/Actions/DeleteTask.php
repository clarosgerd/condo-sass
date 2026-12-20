<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Models\Task;
use Illuminate\Validation\ValidationException;

/**
 * S3 (TAR-08): borra para siempre una tarea archivada. Su número no se vuelve a usar y queda en la
 * auditoría.
 */
final class DeleteTask
{
    public function handle(Task $task): void
    {
        if (! $task->isArchived()) {
            throw ValidationException::withMessages(['task' => __('Archivala antes de borrarla.')]);
        }

        $task->delete();
    }
}
