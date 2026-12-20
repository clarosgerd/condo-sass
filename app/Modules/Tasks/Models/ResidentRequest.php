<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Models;

use App\Models\User;
use App\Modules\Tasks\Enums\RequestStatus;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * T1 (TAR-06): lo que un residente o el guardia le avisa a la administración. No tiene número: lo
 * recibe la tarea. Quién la envió lo ve solo la administración; por eso no va a la auditoría, que
 * también lee el directorio: quién la resolvió y cuándo queda acá.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int|null $user_id
 * @property string $title
 * @property string|null $description
 * @property int $category_id
 * @property int|null $location_id
 * @property int|null $task_id
 * @property int|null $resolved_by
 * @property CarbonImmutable|null $resolved_at
 * @property CarbonImmutable|null $archived_at
 * @property string|null $archive_reason
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $user
 * @property-read TaskCategory|null $category
 * @property-read Location|null $location
 * @property-read Task|null $task
 * @property-read Collection<int, TaskAttachment> $attachments
 */
final class ResidentRequest extends Model
{
    use BelongsToCondominium;

    protected $table = 'task_requests';

    protected $fillable = ['title', 'description', 'category_id', 'location_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'resolved_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function isPending(): bool
    {
        return $this->task_id === null && $this->archived_at === null;
    }

    public function status(): RequestStatus
    {
        return match (true) {
            $this->archived_at !== null => RequestStatus::Closed,
            $this->task === null => RequestStatus::Sent,
            $this->task->status === TaskStatus::Done => RequestStatus::Resolved,
            $this->task->status === TaskStatus::New => RequestStatus::Accepted,
            default => RequestStatus::InProgress,
        };
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<TaskCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(TaskCategory::class, 'category_id');
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /**
     * @return HasMany<TaskAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(TaskAttachment::class, 'request_id')->orderBy('id');
    }
}
