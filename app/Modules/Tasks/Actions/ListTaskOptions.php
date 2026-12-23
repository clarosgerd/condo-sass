<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Task;
use Carbon\CarbonImmutable;

/**
 * RE5 (EGR-06): las tareas del condominio activo a las que se puede aplicar un egreso: las abiertas y
 * las terminadas hace poco (sin archivar), más la que ya tenga el egreso. "007 · Cambiar la bomba".
 */
final class ListTaskOptions
{
    public const int DONE_DAYS = 90;

    /**
     * @return list<array{value: int, label: string}>
     */
    public function handle(?int $keep = null): array
    {
        $since = CarbonImmutable::now()->subDays(self::DONE_DAYS);

        return array_values(Task::query()
            ->where(fn ($query) => $query
                ->where(fn ($open) => $open->whereNull('archived_at')->where(fn ($recent) => $recent
                    ->where('status', '!=', TaskStatus::Done->value)
                    ->orWhere('completed_at', '>=', $since)))
                ->when($keep !== null, fn ($query) => $query->orWhereKey($keep)))
            ->orderByDesc('number')
            ->get(['id', 'number', 'title'])
            ->map(fn (Task $task): array => ['value' => $task->id, 'label' => $task->label().' · '.$task->title])
            ->all());
    }
}
