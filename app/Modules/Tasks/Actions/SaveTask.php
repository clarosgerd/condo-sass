<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Enums\TaskPriority;
use App\Modules\Tasks\Models\Location;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tasks\Support\TaskNotices;
use App\Modules\Tenancy\Actions\ListMembersWithPermission;
use App\Modules\Tenancy\Authorization\Permission;
use App\Shared\Tenancy\Sequences;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * R2 (TAR-02, TAR-03): crea o edita una tarea. Al crearla recibe su número; el estado se cambia con
 * ChangeTaskStatus.
 *
 * La categoría, la ubicación y el responsable tienen que ser del condominio y estar activos. Al
 * editar se aceptan los que ya tenía, aunque después se hayan desactivado. A quien se le asigna, se le
 * avisa (T3).
 */
final class SaveTask
{
    public function __construct(
        private readonly Sequences $sequences,
        private readonly ListMembersWithPermission $members,
        private readonly TaskNotices $notices,
    ) {}

    /**
     * @param  array{title: string, description: string|null, priority: TaskPriority, category_id: int, location_id: int|null, assignee_id: int|null, due_date: CarbonImmutable|null, notes: string|null, is_public?: bool}  $data
     */
    public function handle(?Task $task, array $data, ?int $userId = null): Task
    {
        $this->check('category_id', $data['category_id'], $task?->category_id,
            fn (int $id): bool => TaskCategory::query()->whereKey($id)->where('is_active', true)->exists());
        $this->check('location_id', $data['location_id'], $task?->location_id,
            fn (int $id): bool => Location::query()->whereKey($id)->where('is_active', true)->exists());
        $this->check('assignee_id', $data['assignee_id'], $task?->assignee_id,
            fn (int $id): bool => $this->members->handle(Permission::TasksWork)->whereKey($id)->exists());

        $values = [...$data, 'due_date' => $data['due_date']?->toDateString()];

        if ($task !== null) {
            $task->fill($values)->save();

            if ($task->wasChanged('assignee_id')) {
                $this->notices->assigned($task, $userId);
            }

            return $task;
        }

        return DB::transaction(function () use ($values, $userId): Task {
            $task = new Task($values);
            $task->forceFill(['number' => $this->sequences->next('tasks'), 'created_by' => $userId])->save();
            $this->notices->assigned($task, $userId);

            return $task;
        });
    }

    /**
     * @param  callable(int): bool  $available
     */
    private function check(string $field, ?int $id, ?int $current, callable $available): void
    {
        if ($id !== null && $id !== $current && ! $available($id)) {
            throw ValidationException::withMessages([$field => __('Esa opción ya no está disponible: elegí otra.')]);
        }
    }
}
