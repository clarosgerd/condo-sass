<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Support;

use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Task;

/**
 * @internal T1 (TAR-10): lo que los residentes ven de las tareas públicas: las abiertas y las
 * terminadas hace poco. Nada de quién avisó, quién la tiene, los comentarios ni los archivos.
 */
final class PublicTasks
{
    public const int LIMIT = 50;

    /**
     * @return list<array{id: int, title: string, category_id: string, category: string|null, location: string|null, status: string, status_label: string, created_at: string|null}>
     */
    public static function recent(bool $onlyOpen = false): array
    {
        return array_values(Task::query()->where('is_public', true)->whereNull('archived_at')
            ->where(fn ($query) => $query->where('status', '<>', TaskStatus::Done)
                ->when(! $onlyOpen, fn ($query) => $query->orWhere('completed_at', '>=', now()->subDays(TaskBoard::DONE_DAYS))))
            ->with(['category:id,name', 'location:id,name'])
            ->orderByRaw("status = 'done'")->orderByDesc('id')->limit(self::LIMIT)->get()
            ->map(fn (Task $task): array => [
                'id' => $task->id,
                'title' => $task->title,
                'category_id' => (string) $task->category_id,
                'category' => $task->category?->name,
                'location' => $task->location?->name,
                'status' => $task->status->value,
                'status_label' => $task->status->label(),
                'created_at' => $task->created_at?->toIso8601String(),
            ])->all());
    }
}
