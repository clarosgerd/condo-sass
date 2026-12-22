<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskAttachment;
use App\Modules\Tasks\Support\TaskFiles;
use Illuminate\Validation\ValidationException;

/**
 * S3 (TAR-08): borra para siempre una tarea archivada, con sus comentarios y archivos. Su número no se vuelve a usar y queda en la
 * auditoría.
 */
final class DeleteTask
{
    public function handle(Task $task): void
    {
        if (! $task->isArchived()) {
            throw ValidationException::withMessages(['task' => __('Archivala antes de borrarla.')]);
        }

        $paths = array_values($task->attachments()->get()->map(fn (TaskAttachment $attachment): string => $attachment->file_path)->all());
        $task->delete();
        TaskFiles::delete($paths);
    }
}
