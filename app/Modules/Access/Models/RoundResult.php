<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use App\Modules\Access\Enums\RoundStatus;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * RD1 (ACC-17): cómo quedó una vuelta de una ronda que ya terminó.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $schedule_id
 * @property Carbon $slot_start
 * @property Carbon $slot_end
 * @property RoundStatus $status
 * @property int $expected
 * @property int $done
 * @property list<string> $missing los puntos por los que no se pasó
 * @property Carbon|null $notified_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read RoundSchedule $schedule
 */
final class RoundResult extends Model
{
    use BelongsToCondominium;

    protected $fillable = ['schedule_id', 'slot_start', 'slot_end', 'status', 'expected', 'done', 'missing', 'notified_at'];

    protected function casts(): array
    {
        return [
            'slot_start' => 'datetime',
            'slot_end' => 'datetime',
            'status' => RoundStatus::class,
            'expected' => 'integer',
            'done' => 'integer',
            'missing' => 'array',
            'notified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<RoundSchedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(RoundSchedule::class);
    }
}
