<?php

declare(strict_types=1);

namespace App\Modules\Staff\Models;

use App\Modules\Staff\Enums\StaffAbsenceKind;
use App\Shared\Audit\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * PE2 (PER-04): un permiso, vacaciones o baja de una persona del personal, por fechas. Es de la persona
 * y vale en todos sus condominios; cada condominio dice quién la cubre (StaffReplacement).
 *
 * @property int $id
 * @property int $staff_member_id
 * @property int $organization_id
 * @property StaffAbsenceKind $kind
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property string|null $notes
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class StaffAbsence extends Model
{
    use Audited;

    protected $fillable = ['kind', 'starts_on', 'ends_on', 'notes'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => StaffAbsenceKind::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<StaffMember, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'staff_member_id');
    }

    public function covers(string $day): bool
    {
        return $this->starts_on->toDateString() <= $day && $day <= $this->ends_on->toDateString();
    }

    public function auditType(): string
    {
        return __('Ausencia del personal');
    }

    public function auditLabel(): string
    {
        return ($this->member->name ?? '').' · '.$this->kind->label();
    }

    /** Es de la persona, no de un condominio. */
    public function auditCondominiumId(): ?int
    {
        return null;
    }
}
