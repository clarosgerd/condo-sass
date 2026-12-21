<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Models;

use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * RS2 (RES-07): el área no se puede reservar en [starts_at, ends_at): mantenimiento, feriado, evento
 * del condominio.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $amenity_id
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property string $reason
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Amenity $amenity
 */
final class AmenityBlock extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['amenity_id', 'starts_at', 'ends_at', 'reason', 'created_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    /** @return BelongsTo<Amenity, $this> */
    public function amenity(): BelongsTo
    {
        return $this->belongsTo(Amenity::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOverlapping(Builder $query, \DateTimeInterface $start, \DateTimeInterface $end): void
    {
        $query->where('starts_at', '<', $end)->where('ends_at', '>', $start);
    }

    public function auditType(): string
    {
        return __('Bloqueo de área');
    }

    public function auditLabel(): string
    {
        return $this->amenity->name.' · '.$this->reason;
    }
}
