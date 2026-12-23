<?php

declare(strict_types=1);

namespace App\Modules\Staff\Models;

use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use App\Shared\Tenancy\CondominiumScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * PE2 (PER-03): el turno tipo de una asignación: días de la semana y horario, en la hora del
 * condominio. Si termina antes de empezar, cruza la medianoche y sigue al día siguiente.
 *
 * @property int $id
 * @property int $staff_assignment_id
 * @property int $organization_id
 * @property int $condominium_id
 * @property list<int> $days
 * @property string $starts_at
 * @property string $ends_at
 * @property int $tolerance_minutes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class StaffShift extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['days', 'starts_at', 'ends_at', 'tolerance_minutes'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['days' => 'array', 'tolerance_minutes' => 'integer'];
    }

    /**
     * Los de una administradora, en todos sus condominios.
     *
     * @return Builder<self>
     */
    public static function forOrganization(int $organizationId): Builder
    {
        return self::query()->withoutGlobalScope(CondominiumScope::class)->where('staff_shifts.organization_id', $organizationId);
    }

    /**
     * @return BelongsTo<StaffAssignment, $this>
     */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(StaffAssignment::class, 'staff_assignment_id')->withoutGlobalScope(CondominiumScope::class);
    }

    public function start(): string
    {
        return substr($this->starts_at, 0, 5);
    }

    public function end(): string
    {
        return substr($this->ends_at, 0, 5);
    }

    public function overnight(): bool
    {
        return $this->end() < $this->start();
    }

    /**
     * Minutos desde la medianoche del día del turno: [inicio, fin), con el fin pasado de 1440 si cruza.
     *
     * @return array{int, int}
     */
    public function span(): array
    {
        $start = self::minutes($this->start());
        $end = self::minutes($this->end());

        return [$start, $end <= $start ? $end + 1440 : $end];
    }

    public static function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return $hours * 60 + $minutes;
    }

    public function auditType(): string
    {
        return __('Turno del personal');
    }

    public function auditLabel(): string
    {
        return $this->start().'–'.$this->end();
    }
}
