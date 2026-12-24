<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Models;

use App\Models\User;
use App\Modules\Tasks\Enums\RecurrenceFrequency;
use App\Modules\Tasks\Enums\TaskPriority;
use App\Modules\Tasks\Support\Recurrence;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * RC1 (TAR-12): una tarea recurrente, la regla de la que salen las tareas. Tiene su número R por
 * condominio. Lo que copia a cada tarea (título, categoría, responsable…) es lo mismo que una tarea.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $number
 * @property string $title
 * @property string|null $description
 * @property TaskPriority $priority
 * @property int $category_id
 * @property int|null $location_id
 * @property int|null $assignee_id
 * @property string|null $notes
 * @property bool $is_public
 * @property RecurrenceFrequency $frequency
 * @property int $interval
 * @property list<int>|null $weekdays
 * @property int|null $month_day
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property int $lead_days
 * @property bool $is_active
 * @property CarbonImmutable $active_since el día en que se creó o se reactivó: antes no genera nada
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read TaskCategory|null $category
 * @property-read Location|null $location
 * @property-read User|null $assignee
 * @property-read Collection<int, RecurringTaskRun> $runs
 * @property-read RecurringTaskRun|null $lastRun
 */
final class RecurringTask extends Model
{
    use Audited, BelongsToCondominium;

    /** Hasta cuántos días antes se puede crear la tarea. */
    public const int MAX_LEAD_DAYS = 30;

    protected $fillable = [
        'title', 'description', 'priority', 'category_id', 'location_id', 'assignee_id', 'notes', 'is_public',
        'frequency', 'interval', 'weekdays', 'month_day', 'starts_on', 'ends_on', 'lead_days', 'is_active',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['priority' => 'medium', 'is_public' => false, 'interval' => 1, 'lead_days' => 0, 'is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'priority' => TaskPriority::class,
            'frequency' => RecurrenceFrequency::class,
            'interval' => 'integer',
            'weekdays' => 'array',
            'month_day' => 'integer',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'lead_days' => 'integer',
            'is_public' => 'boolean',
            'is_active' => 'boolean',
            'active_since' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** "R007": como se nombra en pantalla. */
    public function label(): string
    {
        return 'R'.str_pad((string) $this->number, 3, '0', STR_PAD_LEFT);
    }

    public function recurrence(): Recurrence
    {
        return new Recurrence($this->frequency, $this->interval, $this->weekdays ?? [], $this->month_day, $this->starts_on, $this->ends_on);
    }

    /** La próxima fecha desde hoy, o null si está pausada o terminó. */
    public function nextOccurrence(CarbonImmutable $today): ?CarbonImmutable
    {
        return $this->is_active ? $this->recurrence()->nextFrom($today) : null;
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
     * @return HasMany<RecurringTaskRun, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(RecurringTaskRun::class);
    }

    /**
     * RC2: la última ocurrencia que ya creó su tarea.
     *
     * @return HasOne<RecurringTaskRun, $this>
     */
    public function lastRun(): HasOne
    {
        return $this->hasOne(RecurringTaskRun::class)->ofMany('occurs_on', 'max');
    }

    public function auditType(): string
    {
        return __('Tarea recurrente');
    }

    public function auditLabel(): string
    {
        return $this->label().' · '.$this->title;
    }
}
