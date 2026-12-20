<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Support;

use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Listings\TaskList;
use App\Modules\Tasks\Models\Task;
use Illuminate\Database\Eloquent\Collection;

/**
 * @internal R3 (TAR-01): las columnas del tablero, con los filtros de TaskList. Cada una muestra hasta
 * LIMIT tareas (el resto, en la lista); la de finalizadas, solo las de los últimos DONE_DAYS días.
 */
final class TaskBoard
{
    public const int LIMIT = 50;

    public const int DONE_DAYS = 14;

    /**
     * @return list<array{status: TaskStatus, total: int, tasks: Collection<int, Task>}>
     */
    public static function columns(TaskList $list): array
    {
        return array_map(function (TaskStatus $status) use ($list): array {
            $query = $list->matching()->whereNull('archived_at')->where('status', $status);

            if ($status === TaskStatus::Done) {
                $query->where('completed_at', '>=', now()->subDays(self::DONE_DAYS))->orderByDesc('completed_at');
            } else {
                // Primero lo que vence antes; sin fecha, al final.
                $query->orderBy('due_date');
            }

            return [
                'status' => $status,
                'total' => $query->count(),
                'tasks' => $query->orderByDesc('id')->limit(self::LIMIT)->get(),
            ];
        }, TaskStatus::cases());
    }
}
