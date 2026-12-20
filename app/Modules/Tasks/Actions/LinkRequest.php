<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Models\ResidentRequest;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Support\TaskNotices;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * T2 (TAR-07): une una solicitud a una tarea; quien la envió ve en qué está esa tarea. Sirve también
 * para cambiarla de tarea o para retomar una archivada.
 */
final class LinkRequest
{
    public function __construct(private readonly TaskNotices $notices) {}

    public function handle(ResidentRequest $request, Task $task, ?int $userId): void
    {
        if ($task->isArchived()) {
            throw ValidationException::withMessages(['task_id' => __('Esa tarea está archivada: elegí otra.')]);
        }

        $answered = $request->task_id !== null;
        $request->forceFill([
            'task_id' => $task->id, 'archived_at' => null, 'archive_reason' => null,
            'resolved_by' => $userId, 'resolved_at' => CarbonImmutable::now(),
        ])->save();

        // Pasarla de una tarea a otra no es una respuesta nueva.
        if (! $answered) {
            $this->notices->requestAnswered($request->setRelation('task', $task), $userId);
        }
    }
}
