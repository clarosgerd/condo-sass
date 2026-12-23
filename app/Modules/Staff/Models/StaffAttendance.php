<?php

declare(strict_types=1);

namespace App\Modules\Staff\Models;

use App\Modules\Staff\Enums\AttendanceKind;
use App\Modules\Staff\Enums\AttendanceMethod;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * PE3 (PER-05 a PER-07): una marca de entrada o salida de una persona del personal en el condominio.
 * No se borra: si está mal se anula con motivo y, si hace falta, se agrega otra a mano.
 *
 * @property int $id
 * @property int $staff_member_id
 * @property int $organization_id
 * @property int $condominium_id
 * @property AttendanceKind $kind
 * @property Carbon $marked_at
 * @property AttendanceMethod $method
 * @property int|null $recorded_by
 * @property string|null $reason
 * @property string|null $client_uuid
 * @property Carbon|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class StaffAttendance extends Model
{
    use Audited, BelongsToCondominium;

    protected $table = 'staff_attendance';

    protected $fillable = ['kind', 'marked_at', 'method', 'reason'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => AttendanceKind::class,
            'method' => AttendanceMethod::class,
            'marked_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeValid(Builder $query): Builder
    {
        return $query->whereNull('staff_attendance.voided_at');
    }

    /**
     * @return BelongsTo<StaffMember, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'staff_member_id');
    }

    public function auditType(): string
    {
        return __('Asistencia del personal');
    }

    public function auditLabel(): string
    {
        return ($this->member->name ?? '').' · '.$this->kind->label();
    }
}
