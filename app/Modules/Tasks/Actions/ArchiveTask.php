<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Models\Task;
use Carbon\CarbonImmutable;

/**
 * S3 (TAR-08): archiva una tarea, en cualquier estado, o la restaura. Conserva su número y su estado.
 */
final class ArchiveTask
{
    public function handle(Task $task, bool $archive = true): void
    {
        if ($task->isArchived() !== $archive) {
            $task->fill(['archived_at' => $archive ? CarbonImmutable::now() : null])->save();
        }
    }
}
