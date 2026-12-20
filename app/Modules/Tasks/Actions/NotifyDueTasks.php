<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Support\TaskNotices;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;

/**
 * T3 (TAR-11): avisa de las tareas abiertas del condominio activo que vencen mañana, hoy, o que ya
 * vencieron sin aviso. Una vez por fecha límite.
 */
final class NotifyDueTasks
{
    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly TaskNotices $notices,
    ) {}

    /** @return int cuántas tareas avisó */
    public function handle(): int
    {
        $today = CarbonImmutable::now($this->condominium->handle()['timezone'])->toDateString();
        $tasks = Task::query()->whereNull('archived_at')->where('status', '<>', TaskStatus::Done)
            ->where('due_date', '<=', CarbonImmutable::parse($today)->addDay()->toDateString())
            ->whereRaw('due_notified_for IS DISTINCT FROM due_date')
            ->orderBy('due_date')->orderBy('id')->get();

        foreach ($tasks as $task) {
            $task->forceFill(['due_notified_for' => $task->due_date?->toDateString()])->saveQuietly();
        }

        $this->notices->due($tasks->toBase(), $today);

        return $tasks->count();
    }
}
