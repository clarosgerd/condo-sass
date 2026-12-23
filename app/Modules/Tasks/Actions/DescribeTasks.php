<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Models\Task;
use Illuminate\Support\Facades\Gate;

/**
 * RE5 (EGR-06): número, título y estado de tareas del condominio activo, por id. Las de otro
 * condominio no aparecen. `can_view`: si quien pide puede abrir la tarea.
 *
 * @phpstan-type TaskSummary array{id: int, label: string, title: string, status_label: string, can_view: bool}
 */
final class DescribeTasks
{
    /**
     * @param  list<int>  $ids
     * @return array<int, TaskSummary>
     */
    public function handle(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Task::query()->whereKey($ids)->get(['id', 'number', 'title', 'status'])
            ->mapWithKeys(fn (Task $task): array => [$task->id => [
                'id' => $task->id,
                'label' => $task->label(),
                'title' => $task->title,
                'status_label' => $task->status->label(),
                'can_view' => Gate::allows('view', $task),
            ]])->all();
    }
}
