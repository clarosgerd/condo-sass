<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use App\Models\User;
use App\Modules\Access\Enums\AlarmStatus;
use App\Modules\Access\Enums\AlarmType;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * AL1 (ACC-18): una alarma de un residente. La vivienda es de Tenancy: se guarda el id y se describe
 * con DescribeUnits.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int|null $user_id
 * @property int|null $unit_id
 * @property AlarmType $type
 * @property string|null $note
 * @property AlarmStatus $status
 * @property string|null $client_uuid
 * @property Carbon|null $attended_at
 * @property int|null $attended_by
 * @property Carbon|null $closed_at
 * @property int|null $closed_by
 * @property string|null $resolution
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Alarm extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['user_id', 'unit_id', 'type', 'note', 'client_uuid'];

    protected $attributes = ['status' => 'active'];

    protected function casts(): array
    {
        return [
            'type' => AlarmType::class,
            'status' => AlarmStatus::class,
            'attended_at' => 'datetime',
            'closed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function attendant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attended_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', AlarmStatus::open());
    }

    public function auditType(): string
    {
        return __('Alarma');
    }

    public function auditLabel(): string
    {
        return $this->type->label().' #'.$this->id;
    }
}
