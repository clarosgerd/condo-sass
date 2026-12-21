<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Models;

use App\Models\User;
use App\Modules\Reservations\Enums\ReservationStatus;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * RS2 (RES-03): una reserva de un área para una vivienda, en [starts_at, ends_at).
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $amenity_id
 * @property int $unit_id
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property ReservationStatus $status
 * @property string|null $note
 * @property int|null $requested_by
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property bool $by_administration
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Amenity $amenity
 * @property-read User|null $requester
 */
final class Reservation extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = [
        'amenity_id', 'unit_id', 'starts_at', 'ends_at', 'status', 'note', 'requested_by', 'decided_by',
        'decided_at', 'decision_note', 'by_administration',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'decided_at' => 'datetime',
            'by_administration' => 'boolean',
            'status' => ReservationStatus::class,
        ];
    }

    /** @return BelongsTo<Amenity, $this> */
    public function amenity(): BelongsTo
    {
        return $this->belongsTo(Amenity::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** RS4: los pedidos que esperan respuesta de la administración y todavía no empezaron. */
    public static function awaitingDecision(): int
    {
        return self::query()->where('status', ReservationStatus::Pending)->where('starts_at', '>', now())->count();
    }

    /**
     * Las que ocupan el horario (pendientes y aprobadas).
     *
     * @param  Builder<self>  $query
     */
    public function scopeHolding(Builder $query): void
    {
        $query->whereIn('status', ReservationStatus::holding());
    }

    /**
     * Las que se cruzan con [start, end).
     *
     * @param  Builder<self>  $query
     */
    public function scopeOverlapping(Builder $query, \DateTimeInterface $start, \DateTimeInterface $end): void
    {
        $query->where('starts_at', '<', $end)->where('ends_at', '>', $start);
    }

    public function auditType(): string
    {
        return __('Reserva');
    }

    public function auditLabel(): string
    {
        return $this->amenity->name.' · '.$this->starts_at->toDateString();
    }
}
