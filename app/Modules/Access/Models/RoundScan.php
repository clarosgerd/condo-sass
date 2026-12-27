<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use App\Models\User;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * RD1 (ACC-17): un guardia pasó por un punto (escaneó su QR).
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $checkpoint_id
 * @property int|null $scanned_by
 * @property string $client_uuid
 * @property Carbon $scanned_at
 * @property Carbon|null $device_scanned_at la hora del teléfono, si se marcó sin conexión
 * @property string|null $latitude
 * @property string|null $longitude
 * @property int|null $accuracy_m
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read RoundCheckpoint $checkpoint
 * @property-read User|null $scanner
 */
final class RoundScan extends Model
{
    use BelongsToCondominium;

    protected $fillable = ['checkpoint_id', 'scanned_by', 'client_uuid', 'scanned_at', 'device_scanned_at', 'latitude', 'longitude', 'accuracy_m'];

    protected function casts(): array
    {
        return [
            'scanned_at' => 'datetime',
            'device_scanned_at' => 'datetime',
            'accuracy_m' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<RoundCheckpoint, $this>
     */
    public function checkpoint(): BelongsTo
    {
        return $this->belongsTo(RoundCheckpoint::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function scanner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scanned_by');
    }
}
