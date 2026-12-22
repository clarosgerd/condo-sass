<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Models;

use App\Models\User;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * S2 (TAR-05): un comentario de la tarea. No se edita. user_id: quien lo escribió.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $task_id
 * @property int|null $user_id
 * @property string $body
 * @property CarbonImmutable|null $created_at
 * @property-read Task|null $task
 * @property-read User|null $user
 */
final class TaskComment extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['body'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function auditType(): string
    {
        return __('Comentario de tarea');
    }

    public function auditLabel(): string
    {
        return $this->task?->label().' · '.mb_strimwidth($this->body, 0, 60, '…');
    }
}
