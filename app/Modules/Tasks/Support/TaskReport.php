<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Support;

use App\Modules\Billing\Actions\SumExpensesByTask;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Reports\ReportRange;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;

/**
 * @internal RE5 (REP-10): el mantenimiento de un rango en el condominio activo, sobre las tareas creadas
 * en él (archivadas incluidas), por categoría y por ubicación:
 *
 * - Creadas, finalizadas, abiertas hoy y, de las abiertas, vencidas.
 * - Tiempo medio de resolución de las finalizadas (de creada a finalizada), en horas.
 * - Costo: los egresos aplicados a esas tareas (sin anular, de cualquier fecha).
 *
 * @phpstan-type Row array{key: string, name: string, created: int, done: int, open: int, overdue: int, resolution_hours: float|null, cost: int}
 */
final class TaskReport
{
    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly SumExpensesByTask $costs,
    ) {}

    /**
     * @return array{totals: Row, categories: list<Row>, locations: list<Row>}
     */
    public function build(ReportRange $range): array
    {
        $timezone = $this->condominium->handle()['timezone'];
        [$start, $end] = $range->instants($timezone);
        $today = CarbonImmutable::now($timezone)->toDateString();
        $tasks = Task::query()->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->with(['category:id,name', 'location:id,name'])
            ->get();
        $costs = $this->costs->handle(array_values($tasks->pluck('id')->map(fn (mixed $id): int => (int) $id)->all()));

        return [
            'totals' => $this->row('total', __('Total'), $tasks, $costs, $today),
            'categories' => $this->groups($tasks, $costs, $today, fn (Task $task): array => ['c'.$task->category_id, $task->category === null ? __('Sin categoría') : $task->category->name]),
            'locations' => $this->groups($tasks, $costs, $today, fn (Task $task): array => ['l'.($task->location_id ?? 0), $task->location === null ? __('Sin ubicación') : $task->location->name]),
        ];
    }

    /**
     * Una fila por grupo, de la que tiene más tareas a la que menos.
     *
     * @param  Collection<int, Task>  $tasks
     * @param  array<int, int>  $costs
     * @param  Closure(Task): array{0: string, 1: string}  $group  la clave y el nombre del grupo
     * @return list<Row>
     */
    private function groups(Collection $tasks, array $costs, string $today, Closure $group): array
    {
        $buckets = [];
        $names = [];

        foreach ($tasks as $task) {
            [$key, $name] = $group($task);
            $buckets[$key][] = $task;
            $names[$key] = $name;
        }

        $rows = [];

        foreach ($buckets as $key => $bucket) {
            $rows[] = $this->row((string) $key, $names[$key], new Collection($bucket), $costs, $today);
        }

        usort($rows, fn (array $a, array $b): int => [$b['created'], $a['name']] <=> [$a['created'], $b['name']]);

        return $rows;
    }

    /**
     * @param  Collection<int, Task>  $tasks
     * @param  array<int, int>  $costs
     * @return Row
     */
    private function row(string $key, string $name, Collection $tasks, array $costs, string $today): array
    {
        $done = $tasks->filter(fn (Task $task): bool => $task->status === TaskStatus::Done);
        $open = $tasks->reject(fn (Task $task): bool => $task->status === TaskStatus::Done || $task->archived_at !== null);
        $hours = $done->filter(fn (Task $task): bool => $task->completed_at !== null && $task->created_at !== null)
            ->map(fn (Task $task): float => $task->created_at === null || $task->completed_at === null ? 0.0 : $task->created_at->diffInMinutes($task->completed_at) / 60);

        return [
            'key' => $key,
            'name' => $name,
            'created' => $tasks->count(),
            'done' => $done->count(),
            'open' => $open->count(),
            'overdue' => $open->filter(fn (Task $task): bool => $task->isOverdue($today))->count(),
            'resolution_hours' => $hours->isEmpty() ? null : round((float) $hours->avg(), 1),
            'cost' => (int) $tasks->sum(fn (Task $task): int => $costs[$task->id] ?? 0),
        ];
    }
}
