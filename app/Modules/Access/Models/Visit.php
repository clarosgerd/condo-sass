<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use App\Models\User;
use App\Modules\Access\Enums\VisitType;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * K2 (ACC-02): un ingreso en la bitácora de portería. No se borra; las correcciones quedan en la
 * auditoría.
 *
 * @property int $id
 * @property int $condominium_id
 * @property string $client_uuid
 * @property VisitType $type
 * @property string|null $name
 * @property string|null $document CI
 * @property string|null $plate
 * @property int|null $unit_id
 * @property int $access_point_id
 * @property Carbon $entered_at
 * @property Carbon|null $exited_at
 * @property Carbon|null $device_entered_at
 * @property string|null $notes
 * @property int|null $restricted_person_id L1: coincidió con una persona restringida
 * @property string $source guard o invitation
 * @property int|null $visit_invitation_id O1: la invitación con la que entró
 * @property int|null $authorized_visitor_id P2: la visita frecuente que se reconoció
 * @property bool $off_schedule P2: vino fuera de su día u horario
 * @property int|null $registered_by
 * @property int|null $exited_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read AccessPoint $accessPoint
 * @property-read Collection<int, VisitPhoto> $photos
 * @property-read User|null $registrar
 * @property-read RestrictedPerson|null $restriction
 */
final class Visit extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = [
        'client_uuid', 'type', 'name', 'document', 'plate', 'unit_id', 'access_point_id',
        'entered_at', 'exited_at', 'device_entered_at', 'device_exited_at', 'notes', 'restricted_person_id', 'source', 'visit_invitation_id',
        'authorized_visitor_id', 'off_schedule', 'registered_by', 'exited_by',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['type' => 'person', 'source' => 'guard', 'off_schedule' => false];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => VisitType::class,
            'entered_at' => 'datetime',
            'exited_at' => 'datetime',
            'device_entered_at' => 'datetime',
            'device_exited_at' => 'datetime',
            'off_schedule' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<AccessPoint, $this>
     */
    public function accessPoint(): BelongsTo
    {
        return $this->belongsTo(AccessPoint::class);
    }

    /**
     * FV1 (ACC-16): sus fotos, las más viejas primero.
     *
     * @return HasMany<VisitPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(VisitPhoto::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<RestrictedPerson, $this>
     */
    public function restriction(): BelongsTo
    {
        return $this->belongsTo(RestrictedPerson::class, 'restricted_person_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function registrar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    /**
     * Las que todavía no salieron (K3).
     *
     * @param  Builder<Visit>  $query
     */
    public function scopeInside(Builder $query): void
    {
        $query->whereNull('exited_at');
    }

    public function auditType(): string
    {
        return __('Visita');
    }

    public function auditLabel(): string
    {
        return $this->name ?? $this->document ?? '#'.$this->id;
    }
}
