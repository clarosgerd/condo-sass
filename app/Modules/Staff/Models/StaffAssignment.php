<?php

declare(strict_types=1);

namespace App\Modules\Staff\Models;

use App\Modules\Staff\Enums\StaffPosition;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use App\Shared\Tenancy\CondominiumScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * PE1 (PER-02): una persona trabaja en un condominio, con un puesto, desde y (si terminó) hasta. Es del
 * condominio: se crea dentro de él y la administración del condominio la ve. La administradora las lee
 * todas con forOrganization(), sin el condominio activo.
 *
 * @property int $id
 * @property int $staff_member_id
 * @property int $organization_id
 * @property int $condominium_id
 * @property StaffPosition $position
 * @property Carbon $starts_on
 * @property Carbon|null $ends_on
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class StaffAssignment extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['position', 'starts_on', 'ends_on', 'notes'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => StaffPosition::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    /**
     * Las de una administradora, en todos sus condominios.
     *
     * @return Builder<self>
     */
    public static function forOrganization(int $organizationId): Builder
    {
        return self::query()->withoutGlobalScope(CondominiumScope::class)->where('staff_assignments.organization_id', $organizationId);
    }

    /**
     * Vigentes en el día (o que empiezan después: también cuentan como abiertas).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOpenOn(Builder $query, CarbonImmutable $day): Builder
    {
        return $query->where(fn (Builder $open) => $open->whereNull('staff_assignments.ends_on')->orWhere('staff_assignments.ends_on', '>=', $day->toDateString()));
    }

    /**
     * @return BelongsTo<StaffMember, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'staff_member_id');
    }

    /** "current", "upcoming" o "ended", según el día. */
    public function state(CarbonImmutable $today): string
    {
        $day = $today->toDateString();

        return match (true) {
            $this->starts_on->toDateString() > $day => 'upcoming',
            $this->ends_on !== null && $this->ends_on->toDateString() < $day => 'ended',
            default => 'current',
        };
    }

    public function auditType(): string
    {
        return __('Asignación del personal');
    }

    public function auditLabel(): string
    {
        return ($this->member->name ?? '').' · '.$this->position->label();
    }
}
