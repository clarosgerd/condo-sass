<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Enums\TaskPriority;
use App\Modules\Tasks\Models\ResidentRequest;
use App\Modules\Tasks\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * T2 (TAR-07): crea una tarea desde una solicitud y las une. Recién ahí se gasta un número.
 */
final class ConvertRequest
{
    public function __construct(private readonly SaveTask $save, private readonly LinkRequest $link) {}

    /**
     * @param  array{title: string, description: string|null, priority: TaskPriority, category_id: int, location_id: int|null, assignee_id: int|null, due_date: CarbonImmutable|null, notes: string|null, is_public?: bool}  $data
     */
    public function handle(ResidentRequest $request, array $data, ?int $userId): Task
    {
        return DB::transaction(function () use ($request, $data, $userId): Task {
            // Bloqueada: dos personas a la vez no crean dos tareas para la misma solicitud.
            $locked = ResidentRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->task_id !== null) {
                throw ValidationException::withMessages(['title' => __('Esa solicitud ya tiene una tarea.')]);
            }

            $task = $this->save->handle(null, $data, $userId);
            $this->link->handle($locked, $task, $userId);

            return $task;
        });
    }
}
