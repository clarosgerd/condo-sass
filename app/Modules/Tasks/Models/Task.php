<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Models;

use App\Models\User;
use App\Modules\Tasks\Enums\TaskPriority;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * R2 (TAR-02, TAR-03): una tarea del condominio, con su número correlativo. La ven la administración,
 * el directorio y quien la tiene asignada. Si es pública (TAR-10), los residentes ven el título, la
 * categoría, la ubicación y el estado.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $number
 * @property string $title
 * @property string|null $description
 * @property TaskStatus $status
 * @property TaskPriority $priority
 * @property int $category_id
 * @property int|null $location_id
 * @property int|null $assignee_id
 * @property int|null $created_by
 * @property CarbonImmutable|null $due_date
 * @property string|null $notes
 * @property bool $is_public
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $due_notified_for
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read TaskCategory|null $category
 * @property-read Location|null $location
 * @property-read User|null $assignee
 * @property-read User|null $creator
 * @property-read Collection<int, TaskAttachment> $attachments
 * @property-read Collection<int, TaskComment> $comments
 * @property-read Collection<int, ResidentRequest> $requests
 * @property-read RecurringTaskRun|null $recurringRun
 */
final class Task extends Model
{
    use Audited, BelongsToCondominium;

    /** Con cuántos días de anticipación una tarea se marca como próxima a vencer. */
    public const int DUE_SOON_DAYS = 3;

    protected $fillable = ['title', 'description', 'status', 'priority', 'category_id', 'location_id', 'assignee_id', 'due_date', 'notes', 'is_public', 'archived_at'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'new', 'priority' => 'medium', 'is_public' => false];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'priority' => TaskPriority::class,
            'due_date' => 'immutable_date',
            'is_public' => 'boolean',
            'completed_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
            'due_notified_for' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** "007": como se nombra en pantalla y en los avisos. */
    public function label(): string
    {
        return str_pad((string) $this->number, 3, '0', STR_PAD_LEFT);
    }

    /**
     * @param  string  $today  el día de hoy del condominio (AAAA-MM-DD)
     */
    public function isOverdue(string $today): bool
    {
        return $this->status !== TaskStatus::Done && $this->due_date !== null && $this->due_date->toDateString() < $today;
    }

    /**
     * @param  string  $today  el día de hoy del condominio (AAAA-MM-DD)
     */
    public function isDueSoon(string $today): bool
    {
        return $this->status !== TaskStatus::Done && $this->due_date !== null && ! $this->isOverdue($today)
            && $this->due_date->toDateString() <= CarbonImmutable::parse($today)->addDays(self::DUE_SOON_DAYS)->toDateString();
    }

    /**
     * Lo que ve quien hace tareas: las que tiene asignadas y las privadas a las que lo sumaron (TV1).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function forWorker(Builder $query, int $userId): void
    {
        $query->where(fn (Builder $mine) => $mine->where('assignee_id', $userId)
            ->orWhere(fn (Builder $added) => $added->where('is_public', false)->whereExists(fn ($staff) => $staff
                ->from('task_staff')->whereColumn('task_staff.task_id', 'tasks.id')->where('task_staff.user_id', $userId))));
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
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
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<TaskAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(TaskAttachment::class)->orderBy('id');
    }

    /**
     * @return HasMany<TaskComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class)->orderBy('id');
    }

    /**
     * T2: las solicitudes que se atienden con esta tarea.
     *
     * @return HasMany<ResidentRequest, $this>
     */
    public function requests(): HasMany
    {
        return $this->hasMany(ResidentRequest::class)->orderBy('id');
    }

    /**
     * RC2 (TAR-12): la ocurrencia de la recurrente que la creó, si salió de una.
     *
     * @return HasOne<RecurringTaskRun, $this>
     */
    public function recurringRun(): HasOne
    {
        return $this->hasOne(RecurringTaskRun::class, 'task_id');
    }

    public function auditType(): string
    {
        return __('Tarea');
    }

    public function auditLabel(): string
    {
        return $this->label().' · '.$this->title;
    }
}
