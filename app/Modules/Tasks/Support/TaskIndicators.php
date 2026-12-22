<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Support;

use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Listings\TaskList;
use App\Modules\Tasks\Models\ResidentRequest;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Dashboard\Indicator;
use Carbon\CarbonImmutable;

/**
 * RE1 (REP-01): las tareas vencidas (abiertas, sin archivar, con fecha límite pasada) y las solicitudes
 * de los residentes que todavía no tienen tarea ni se archivaron. Las mismas que muestran sus listas.
 */
final class TaskIndicators
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    /** @return list<Indicator> */
    public function overdue(): array
    {
        $today = CarbonImmutable::now($this->condominium->handle()['timezone'])->toDateString();
        $count = Task::query()->whereNull('archived_at')->where('status', '<>', TaskStatus::Done)->where('due_date', '<', $today)->count();

        return [new Indicator('tasks_overdue', 'pending', __('Tareas vencidas'), $count, 'count', null,
            route('condominium.tasks.index', ['status' => TaskList::OVERDUE]), $count > 0 ? 'danger' : 'neutral', order: 70)];
    }

    /** @return list<Indicator> */
    public function requests(): array
    {
        $count = ResidentRequest::query()->whereNull('task_id')->whereNull('archived_at')->count();

        return [new Indicator('requests_unanswered', 'pending', __('Solicitudes sin responder'), $count, 'count', null,
            route('condominium.tasks.requests.index'), $count > 0 ? 'warning' : 'neutral', order: 75)];
    }
}
