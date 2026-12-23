<?php

declare(strict_types=1);

namespace App\Modules\Staff\Models;

use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * PE2 (PER-04): quién cubre a una persona ausente en un condominio. Otra persona activa del personal
 * de la administradora, que no esté ausente esos días.
 *
 * @property int $id
 * @property int $staff_absence_id
 * @property int $organization_id
 * @property int $condominium_id
 * @property int $replacement_id
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class StaffReplacement extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['notes'];

    /**
     * @return BelongsTo<StaffAbsence, $this>
     */
    public function absence(): BelongsTo
    {
        return $this->belongsTo(StaffAbsence::class, 'staff_absence_id');
    }

    /**
     * @return BelongsTo<StaffMember, $this>
     */
    public function replacement(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'replacement_id');
    }

    public function auditType(): string
    {
        return __('Reemplazo del personal');
    }

    public function auditLabel(): string
    {
        return ($this->replacement->name ?? '').' · '.($this->absence->member->name ?? '');
    }
}
