<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Models;

use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * RC2 (TAR-12): una ocurrencia de una tarea recurrente que ya creó su tarea. Única por regla y fecha:
 * así no se crea dos veces, aunque el comando corra de nuevo o la tarea se borre (queda sin tarea).
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $recurring_task_id
 * @property CarbonImmutable $occurs_on
 * @property int|null $task_id
 * @property CarbonImmutable|null $created_at
 * @property-read RecurringTask|null $recurringTask
 * @property-read Task|null $task
 */
final class RecurringTaskRun extends Model
{
    use BelongsToCondominium;

    public const UPDATED_AT = null;

    protected $fillable = ['recurring_task_id', 'occurs_on', 'task_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['occurs_on' => 'immutable_date', 'created_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<RecurringTask, $this>
     */
    public function recurringTask(): BelongsTo
    {
        return $this->belongsTo(RecurringTask::class);
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
