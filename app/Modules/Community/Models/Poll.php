<?php

declare(strict_types=1);

namespace App\Modules\Community\Models;

use App\Modules\Community\Enums\PollMode;
use App\Modules\Community\Enums\PollStatus;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * VT1 (COM-03): una votación o encuesta.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int|null $meeting_id MT1: la reunión en la que se vota
 * @property int|null $created_by
 * @property string $title
 * @property string|null $description
 * @property PollMode $mode
 * @property int|null $quorum_percent
 * @property PollStatus $status
 * @property Carbon|null $closes_at
 * @property Carbon|null $opened_at
 * @property int|null $opened_by
 * @property Carbon|null $closed_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $reminded_at
 * @property int|null $eligible_count
 * @property string|null $eligible_weight
 * @property array{options: list<array{id: int, label: string, votes: int, weight: float, percent: float}>, cast_count: int, cast_weight: float, participation: float, quorum_reached: bool}|null $results
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Poll extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['meeting_id', 'title', 'description', 'mode', 'quorum_percent', 'closes_at'];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return [
            'mode' => PollMode::class,
            'status' => PollStatus::class,
            'quorum_percent' => 'integer',
            'closes_at' => 'datetime',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'reminded_at' => 'datetime',
            'meeting_id' => 'integer',
            'eligible_count' => 'integer',
            'results' => 'array',
        ];
    }

    /**
     * @return HasMany<PollOption, $this>
     */
    public function options(): HasMany
    {
        return $this->hasMany(PollOption::class)->orderBy('position');
    }

    /**
     * @return BelongsTo<Meeting, $this>
     */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    /**
     * @return HasMany<PollBallot, $this>
     */
    public function ballots(): HasMany
    {
        return $this->hasMany(PollBallot::class);
    }

    public function auditType(): string
    {
        return __('Votación');
    }

    public function auditLabel(): string
    {
        return $this->title;
    }
}
