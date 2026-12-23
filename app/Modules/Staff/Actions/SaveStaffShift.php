<?php

declare(strict_types=1);

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffShift;
use App\Modules\Staff\Support\StaffCalendar;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PE2 (PER-03): el turno tipo de una asignación. Los turnos de una misma asignación no se pisan, ni
 * siquiera el que cruza la medianoche con el del día siguiente. Una asignación terminada no suma turnos.
 */
final class SaveStaffShift
{
    private const int WEEK = 7 * 1440;

    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @param  array{days: list<int>, starts_at: string, ends_at: string, tolerance_minutes: int}  $data
     */
    public function handle(StaffAssignment $assignment, ?StaffShift $shift, array $data): StaffShift
    {
        if ($assignment->state(StaffCalendar::today()) === 'ended') {
            throw ValidationException::withMessages(['days' => __('La asignación ya terminó: no lleva turnos nuevos.')]);
        }

        $days = array_values(array_unique($data['days']));
        sort($days);

        return $this->tenant->run($assignment->condominium_id, fn (): StaffShift => DB::transaction(function () use ($assignment, $shift, $data, $days): StaffShift {
            $assignment->newQuery()->withoutGlobalScopes()->whereKey($assignment->id)->lockForUpdate()->first();
            $candidate = (new StaffShift)->forceFill(['days' => $days, 'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at']]);
            $others = StaffShift::query()->where('staff_assignment_id', $assignment->id)
                ->when($shift !== null, fn ($query) => $query->whereKeyNot($shift->id))->get();

            foreach ($others as $other) {
                if ($this->overlaps($candidate, $other)) {
                    throw ValidationException::withMessages(['starts_at' => __('Se pisa con otro turno de la misma asignación (:from a :to).', ['from' => $other->start(), 'to' => $other->end()])]);
                }
            }

            $shift ??= new StaffShift;
            $shift->fill([...$data, 'days' => $days]);
            $shift->forceFill(['staff_assignment_id' => $assignment->id, 'organization_id' => $assignment->organization_id])->save();

            return $shift;
        }));
    }

    /** En la semana, como tramos de minutos; el domingo que cruza la medianoche sigue el lunes. */
    private function overlaps(StaffShift $one, StaffShift $other): bool
    {
        foreach ($this->intervals($one) as [$start, $end]) {
            foreach ($this->intervals($other) as [$otherStart, $otherEnd]) {
                foreach ([-self::WEEK, 0, self::WEEK] as $shiftBy) {
                    if ($start < $otherEnd + $shiftBy && $otherStart + $shiftBy < $end) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /** @return list<array{int, int}> */
    private function intervals(StaffShift $shift): array
    {
        [$start, $end] = $shift->span();

        return array_map(fn (int $day): array => [($day - 1) * 1440 + $start, ($day - 1) * 1440 + $end], $shift->days);
    }
}
