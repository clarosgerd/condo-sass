<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\ResidentRequest;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Support\TaskNotices;
use Carbon\CarbonImmutable;

/**
 * R2 (TAR-01): cambia el estado de una tarea. Al finalizarla guarda cuándo; al reabrirla, lo borra.
 * Avisa a la administración cuando queda en revisión y a quienes la pidieron cuando se finaliza (T3).
 */
final class ChangeTaskStatus
{
    public function __construct(private readonly TaskNotices $notices) {}

    public function handle(Task $task, TaskStatus $status, ?int $userId = null): Task
    {
        if ($task->status !== $status) {
            $task->fill(['status' => $status]);
            $task->forceFill(['completed_at' => $status === TaskStatus::Done ? CarbonImmutable::now() : null])->save();

            if ($status === TaskStatus::InReview) {
                $this->notices->inReview($task, $userId);
            } elseif ($status === TaskStatus::Done) {
                $task->load('requests')->requests->each(fn (ResidentRequest $request) => $this->notices->requestAnswered($request->setRelation('task', $task), $userId));
            }
        }

        return $task;
    }
}
