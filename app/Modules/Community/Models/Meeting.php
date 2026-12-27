<?php

declare(strict_types=1);

namespace App\Modules\Community\Models;

use App\Modules\Community\Enums\MeetingAudience;
use App\Modules\Community\Enums\MeetingModality;
use App\Modules\Community\Enums\MeetingQuorumBasis;
use App\Modules\Community\Enums\MeetingStatus;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * MT1 (COM-04): una reunión del condominio, de la convocatoria al acta.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int|null $created_by
 * @property string $title
 * @property string|null $agenda un punto por línea
 * @property MeetingAudience $audience
 * @property MeetingModality $modality
 * @property Carbon|null $starts_at
 * @property int $duration_minutes
 * @property string|null $location
 * @property string|null $link
 * @property MeetingQuorumBasis $quorum_basis
 * @property int|null $quorum_percent
 * @property MeetingStatus $status
 * @property Carbon|null $called_at
 * @property int|null $called_by
 * @property Carbon|null $reminded_at
 * @property Carbon|null $closed_at
 * @property int|null $closed_by
 * @property Carbon|null $cancelled_at
 * @property int|null $eligible_count
 * @property string|null $eligible_weight
 * @property string|null $minutes
 * @property array<string, mixed>|null $summary
 * @property int|null $document_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Meeting extends Model
{
    use Audited, BelongsToCondominium;

    /** Desde cuánto antes del inicio se puede tocar «Unirme». */
    public const int JOIN_BEFORE_MINUTES = 30;

    /** Hasta cuánto después del final previsto. */
    public const int JOIN_AFTER_MINUTES = 60;

    protected $fillable = ['title', 'agenda', 'audience', 'modality', 'starts_at', 'duration_minutes', 'location', 'link', 'quorum_basis', 'quorum_percent'];

    protected $attributes = ['status' => 'draft', 'quorum_basis' => 'units', 'duration_minutes' => 60];

    /** El link de la sala no va a la auditoría. */
    protected $hidden = ['link'];

    protected function casts(): array
    {
        return [
            'audience' => MeetingAudience::class,
            'modality' => MeetingModality::class,
            'quorum_basis' => MeetingQuorumBasis::class,
            'status' => MeetingStatus::class,
            'starts_at' => 'datetime',
            'duration_minutes' => 'integer',
            'quorum_percent' => 'integer',
            'called_at' => 'datetime',
            'reminded_at' => 'datetime',
            'closed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'eligible_count' => 'integer',
            'summary' => 'array',
        ];
    }

    /**
     * @return HasMany<MeetingAttendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(MeetingAttendance::class);
    }

    /**
     * @return HasMany<Poll, $this>
     */
    public function polls(): HasMany
    {
        return $this->hasMany(Poll::class)->orderBy('id');
    }

    /**
     * Los puntos del orden del día, uno por línea.
     *
     * @return list<string>
     */
    public function agendaItems(): array
    {
        return array_values(array_filter(array_map(trim(...), explode("\n", (string) $this->agenda)), fn (string $item): bool => $item !== ''));
    }

    public function endsAt(): ?CarbonInterface
    {
        return $this->starts_at?->copy()->addMinutes($this->duration_minutes);
    }

    /** Si ahora se puede entrar con «Unirme»: de media hora antes a una hora después del final. */
    public function joinable(?CarbonInterface $now = null): bool
    {
        $now ??= now();

        return $this->status === MeetingStatus::Called
            && $this->modality->hasLink()
            && $this->starts_at !== null
            && $now->greaterThanOrEqualTo($this->starts_at->copy()->subMinutes(self::JOIN_BEFORE_MINUTES))
            && $now->lessThanOrEqualTo($this->starts_at->copy()->addMinutes($this->duration_minutes + self::JOIN_AFTER_MINUTES));
    }

    public function auditType(): string
    {
        return __('Reunión');
    }

    public function auditLabel(): string
    {
        return $this->title;
    }
}
