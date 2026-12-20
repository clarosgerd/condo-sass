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
 * S1 (TAR-04): un archivo de la tarea, en el disco privado. user_id: quien lo subió.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $task_id
 * @property int|null $user_id
 * @property string $file_path
 * @property string $file_name
 * @property string $mime_type
 * @property int $file_size
 * @property CarbonImmutable|null $created_at
 * @property-read Task|null $task
 * @property-read User|null $user
 */
final class TaskAttachment extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['file_path', 'file_name', 'mime_type', 'file_size'];

    /** @var list<string> */
    protected array $auditExcept = ['file_path'];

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
        return __('Adjunto de tarea');
    }

    public function auditLabel(): string
    {
        return $this->task?->label().' · '.$this->file_name;
    }
}
