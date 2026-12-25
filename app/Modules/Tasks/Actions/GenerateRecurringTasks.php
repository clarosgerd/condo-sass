<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Models\RecurringTask;
use App\Modules\Tasks\Models\RecurringTaskRun;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Support\Recurrence;
use App\Modules\Tasks\Support\TaskNotices;
use App\Modules\Tasks\Support\TaskViewers;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListMembersWithPermission;
use App\Modules\Tenancy\Authorization\Permission;
use App\Shared\Tenancy\Sequences;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * RC2 (TAR-12): crea las tareas de las recurrentes activas del condominio activo.
 *
 * - Una ocurrencia se crea cuando faltan los días de anticipación de la regla o menos. La fecha
 *   límite de la tarea es la de la ocurrencia.
 * - Se crea aunque la anterior siga abierta.
 * - Cada ocurrencia, una sola vez (recurring_task_runs): correrlo de nuevo no repite, y borrar la
 *   tarea no hace que vuelva.
 * - De lo que ya pasó sin crearse (días en que no corrió), solo la última. Lo de antes de crear o
 *   reactivar la regla, nada.
 * - Copia la regla tal como está: con la categoría o la ubicación aunque se hayan desactivado. Si el
 *   responsable ya no hace tareas, queda sin responsable. Se le avisa como a cualquier asignación.
 * - TV1 (TAR-13): también quién más la ve. Del personal, solo quienes siguen haciendo tareas.
 */
final class GenerateRecurringTasks
{
    public function __construct(
        private readonly Sequences $sequences,
        private readonly ListMembersWithPermission $members,
        private readonly DescribeActiveCondominium $condominium,
        private readonly TaskNotices $notices,
    ) {}

    /** @return int cuántas tareas creó */
    public function handle(): int
    {
        $today = Recurrence::day(CarbonImmutable::now($this->condominium->handle()['timezone']));
        /** @var list<int> $workers */
        $workers = $this->members->handle(Permission::TasksWork)->pluck('users.id')->map(fn (mixed $id): int => (int) $id)->all();
        $created = [];

        foreach (RecurringTask::query()->where('is_active', true)->orderBy('number')->pluck('id') as $id) {
            $created = [...$created, ...DB::transaction(fn (): array => $this->generate((int) $id, $today, $workers))];
        }

        foreach ($created as $task) {
            $this->notices->assigned($task, null);
        }

        return count($created);
    }

    /**
     * Las fechas de la regla que tienen que tener su tarea hoy.
     *
     * @return list<CarbonImmutable>
     */
    public static function due(RecurringTask $recurring, CarbonImmutable $today): array
    {
        $from = Recurrence::day($recurring->starts_on)->max(Recurrence::day($recurring->active_since));

        if ($recurring->lastRun !== null) {
            $from = $from->max(Recurrence::day($recurring->lastRun->occurs_on)->addDay());
        }

        $dates = $recurring->recurrence()->between($from, $today->addDays($recurring->lead_days));
        $past = array_values(array_filter($dates, fn (CarbonImmutable $date): bool => $date->lt($today)));
        $coming = array_values(array_filter($dates, fn (CarbonImmutable $date): bool => $date->gte($today)));

        return $past === [] ? $coming : [end($past), ...$coming];
    }

    /**
     * @param  list<int>  $workers
     * @return list<Task>
     */
    private function generate(int $id, CarbonImmutable $today, array $workers): array
    {
        // Con la fila tomada, dos corridas a la vez no crean la misma ocurrencia.
        $recurring = RecurringTask::query()->lockForUpdate()->with('lastRun')->find($id);

        if ($recurring === null || ! $recurring->is_active) {
            return [];
        }

        $tasks = [];
        $viewers = TaskViewers::of($recurring);
        $staff = array_values(array_intersect($viewers['staff'], $workers));

        foreach (self::due($recurring, $today) as $date) {
            $task = new Task([
                'title' => $recurring->title,
                'description' => $recurring->description,
                'priority' => $recurring->priority,
                'category_id' => $recurring->category_id,
                'location_id' => $recurring->location_id,
                'assignee_id' => in_array($recurring->assignee_id, $workers, true) ? $recurring->assignee_id : null,
                'due_date' => $date->toDateString(),
                'notes' => $recurring->notes,
                'is_public' => $recurring->is_public,
            ]);
            $task->forceFill(['number' => $this->sequences->next('tasks')])->save();
            RecurringTaskRun::query()->create(['recurring_task_id' => $recurring->id, 'occurs_on' => $date->toDateString(), 'task_id' => $task->id]);
            $row = ['condominium_id' => $task->condominium_id, 'task_id' => $task->id];
            DB::table('task_staff')->insert(array_map(fn (int $id): array => [...$row, 'user_id' => $id], $staff));
            DB::table('task_units')->insert(array_map(fn (int $id): array => [...$row, 'unit_id' => $id], $viewers['units']));
            $tasks[] = $task;
        }

        return $tasks;
    }
}
